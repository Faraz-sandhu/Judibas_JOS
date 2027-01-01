<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Services\{AccountingAccess as Access, Ledger};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BudgetController
{
    private function scope(Request $request, string $permission): array
    {
        $v = $request->validate([
            'company_id' => 'required|integer', 'month' => 'nullable|date_format:Y-m',
            'from' => 'required_without:month|nullable|date_format:Y-m-d',
            'to' => 'required_without:month|nullable|date_format:Y-m-d',
        ]);
        Access::company($request, (int)$v['company_id'], $permission);
        if (!empty($v['month'])) {
            $month = Carbon::createFromFormat('!Y-m', $v['month']);
            $from = $month->copy()->startOfMonth()->toDateString();
            $to = $month->copy()->endOfMonth()->toDateString();
            if ((!empty($v['from']) && $v['from'] !== $from) || (!empty($v['to']) && $v['to'] !== $to)) {
                throw ValidationException::withMessages(['month' => 'Month and date range must refer to the same complete month.']);
            }
            return ['company_id' => $v['company_id'], 'month' => $v['month'], 'from' => $from, 'to' => $to, 'period_label' => $month->format('F Y')];
        }
        if ($v['to'] < $v['from']) throw ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        return ['company_id' => $v['company_id'], 'month' => null, 'from' => $v['from'], 'to' => $v['to'], 'period_label' => $v['from'].' to '.$v['to']];
    }

    public function index(Request $request)
    {
        $v = $this->scope($request, 'budget.view');
        $company = (int)$v['company_id'];
        $book = Ledger::book($company);
        $accounts = DB::table('accounting_accounts')->where('company_id', $company)->whereIn('root_type', ['Income', 'Expense'])->orderBy('code')->get();
        $budget = DB::table('accounting_budgets')->where('company_id', $company)->where('from_date', $v['from'])->where('to_date', $v['to'])->first();
        $estimates = json_decode($budget->estimates ?? '{}', true) ?: [];
        $actual = DB::table('accounting_journal_lines as l')->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
            ->where('l.company_id', $company)->where('j.company_id', $company)
            ->whereIn('l.account_id', $accounts->pluck('id'))->whereIn('j.status', ['posted','reversed'])
            ->whereBetween('j.posting_date', [$v['from'], $v['to']])->groupBy('l.account_id')
            ->selectRaw('l.account_id,SUM(l.debit_minor-l.credit_minor) as amount')->pluck('amount', 'account_id');
        $byId = $accounts->keyBy('id');
        $totals = [];
        $summary = ['Income' => ['estimated' => 0, 'actual' => 0], 'Expense' => ['estimated' => 0, 'actual' => 0]];
        foreach ($accounts as $account) {
            if ($account->is_group) continue;
            $estimated = (int)($estimates[$account->id] ?? 0);
            $amount = (int)($actual[$account->id] ?? 0) * ($account->root_type === 'Income' ? -1 : 1);
            $summary[$account->root_type]['estimated'] += $estimated;
            $summary[$account->root_type]['actual'] += $amount;
            $node = $account; $seen = [];
            while ($node && !isset($seen[$node->id])) {
                $seen[$node->id] = true;
                $totals[$node->id][0] = ($totals[$node->id][0] ?? 0) + $estimated;
                $totals[$node->id][1] = ($totals[$node->id][1] ?? 0) + $amount;
                $node = $byId->get($node->parent_id);
            }
        }
        $summaries = [];
        foreach ($summary as $root => $values) {
            $remaining = $values['estimated'] - $values['actual'];
            $summaries[strtolower($root)] = [
                'estimated' => Ledger::money($values['estimated']), 'actual' => Ledger::money($values['actual']),
                'remaining' => Ledger::money($remaining), 'variance' => Ledger::money($root === 'Income' ? -$remaining : $remaining),
            ];
        }
        return [
            'company_id' => $company, 'version' => $budget->version ?? 0, 'saved' => (bool)$budget,
            'currency' => $book->currency, 'month' => $v['month'], 'from' => $v['from'], 'to' => $v['to'], 'period_label' => $v['period_label'],
            'rows' => $accounts->map(function ($account) use ($totals) {
                [$estimated, $amount] = $totals[$account->id] ?? [0,0];
                $remaining = $estimated - $amount;
                return (array)$account + ['estimated' => Ledger::money($estimated), 'actual' => Ledger::money($amount), 'remaining' => Ledger::money($remaining), 'variance' => Ledger::money($account->root_type === 'Income' ? -$remaining : $remaining)];
            }),
            // Preserve the original expense-only summary keys for existing clients.
            'summary' => $summaries['expense'] + $summaries,
        ];
    }

    public function save(Request $request)
    {
        $v = $this->scope($request, 'budget.manage');
        $input = $request->validate(['version' => 'required|integer|min:0', 'lines' => 'present|array|max:10000', 'lines.*.account_id' => 'required|integer|distinct', 'lines.*.estimated' => 'required|numeric|min:0|max:9999999999.99']);
        $company = (int)$v['company_id'];
        DB::transaction(function () use ($request, $v, $input, $company) {
            Ledger::lock($company);
            $query = DB::table('accounting_budgets')->where('company_id', $company)->where('from_date', $v['from'])->where('to_date', $v['to']);
            $old = (clone $query)->lockForUpdate()->first();
            abort_unless((int)($old->version ?? 0) === (int)$input['version'], 409, 'Budget changed. Reload before saving.');
            $accounts = DB::table('accounting_accounts')->where('company_id', $company)->whereIn('root_type', ['Income','Expense'])->where('is_group', false)->pluck('id')->all();
            // Retain hidden historical estimates. Changing this report must never
            // erase old asset/liability/equity budgets or another period's data.
            $values = json_decode($old->estimates ?? '{}', true) ?: [];
            foreach ($input['lines'] as $line) {
                abort_unless(in_array((int)$line['account_id'], $accounts, true), 422, 'Select an Income or Expense ledger account in this company.');
                $values[$line['account_id']] = Ledger::minor((string)$line['estimated']);
            }
            $payload = ['estimates' => json_encode($values), 'version' => ($old->version ?? 0) + 1, 'updated_at' => now()];
            if ($old) $query->update($payload);
            else DB::table('accounting_budgets')->insert($payload + ['company_id' => $company, 'from_date' => $v['from'], 'to_date' => $v['to'], 'created_at' => now()]);
            Access::audit($request, $company, 'Budget saved', $v['from'].' to '.$v['to']);
        });
        return ['message' => 'Budget saved.'];
    }
}
