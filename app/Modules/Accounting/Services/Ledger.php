<?php

namespace App\Modules\Accounting\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Ledger
{
    public const MAX_MINOR = 999999999999;

    public static function minor(mixed $amount): int
    {
        abort_unless(is_string($amount) || is_int($amount) || is_float($amount), 422, 'Enter a valid monetary amount.');
        $text = (string) $amount;
        abort_unless(preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text), 422, 'Amounts must be positive numbers with at most two decimal places.');
        [$whole, $fraction] = array_pad(explode('.', $text), 2, '');
        $minor = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        abort_if($minor > self::MAX_MINOR, 422, 'The amount exceeds the supported limit.');

        return $minor;
    }

    public static function money(int $minor): string
    {
        return ($minor < 0 ? '-' : '').intdiv(abs($minor), 100).'.'.str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function lock(int $company): void
    {
        DB::table('communication_companies')->where('id', $company)->lockForUpdate()->first();
    }

    public static function book(int $company): object
    {
        $book = DB::table('accounting_books')->where('company_id', $company)->first();
        abort_unless($book, 422, 'Set up the company books before entering transactions.');

        return GlobalPolicy::apply($book);
    }

    public static function dateOverride(?Request $actor): bool
    {
        return $actor && $actor->hasSession() && \App\Services\PlatformAccess::super($actor);
    }

    public static function checkDate(object $book, string $date, bool $allowFutureDraft = false, ?Request $actor = null): void
    {
        $override=self::dateOverride($actor);
        if (DB::getDriverName()==='pgsql' && DB::transactionLevel()>0) DB::select("SELECT set_config('judibas.accounting_date_override', ?, true)",[$override?'on':'off']);
        if ($override) return;
        abort_if($date < $book->start_date, 422, 'The posting date is before the start of these books.');
        abort_if($book->locked_through && $date <= $book->locked_through, 422, 'This accounting period is locked. Choose an open posting date.');
        abort_if(!$allowFutureDraft && $date > now()->toDateString(), 422, 'Future-dated entries cannot be posted.');
    }

    public static function lines(int $company, array $input, bool $allowUnlinked = false): array
    {
        $lines = [];
        $debit = $credit = 0;
        foreach ($input as $index => $line) {
            $account = DB::table('accounting_accounts')->where('company_id', $company)->where('id', $line['account_id'])->first();
            abort_unless($account && $account->active && ! $account->is_group, 422, 'Choose an active ledger account in this company for every line.');
            $partyId = null;
            if (in_array($account->account_type, ['Receivable','Payable'], true)) {
                $kind = $account->account_type === 'Receivable' ? 'customer' : 'supplier';
                $mapped = DB::table('accounting_parties')->where('company_id',$company)->where('account_id',$account->id)->first();
                $partyId = $mapped?->id ?? ($line['party_id'] ?? null);
                $party = DB::table('accounting_parties')->where('company_id',$company)->where('id',$partyId)->where('kind',$kind)->where('active',true)->first();
                abort_unless($party || ($allowUnlinked && !$mapped && empty($line['party_id'])),422,'Select the matching active customer or supplier for the control account.');
                abort_if($mapped && !empty($line['party_id']) && (int)$line['party_id'] !== $mapped->id,422,'This account belongs to a different customer or supplier.');
            }
            $d = self::minor($line['debit']);
            $c = self::minor($line['credit']);
            abort_unless(($d > 0 && $c === 0) || ($c > 0 && $d === 0), 422, 'Each line must contain either a debit or a credit, never both.');
            $debit += $d;
            $credit += $c;
            $lines[] = ['company_id' => $company, 'account_id' => $account->id, 'position' => $index + 1, 'debit_minor' => $d, 'credit_minor' => $c, 'description' => $line['description'] ?? null]+['party_id'=>$partyId?(int)$partyId:null];
        }
        abort_unless(count($lines) >= 2 && $debit === $credit && $debit > 0, 422, 'Total debits must equal total credits and be greater than zero.');

        return $lines;
    }

    public static function validateCashVoucher(int $company, string $kind, array $lines, ?string $person): void
    {
        if (!isset(VoucherTypes::TYPES[$kind])) return;
        [$prefix,$label,$permission,$accountType,$receipt] = VoucherTypes::TYPES[$kind];
        abort_unless(count($lines)>=2,422,'Add a settlement account and at least one detail line.');
        abort_if(trim($person ?? '')==='',422,'Enter the person, organisation or payment purpose.');
        $accounts=DB::table('accounting_accounts')->where('company_id',$company)->whereIn('id',array_column($lines,'account_id'))->get()->keyBy('id');
        if($kind==='contra'){
            abort_unless(count($lines)===2,422,'A contra voucher needs one source and one destination account.');
            foreach($lines as $line){$account=$accounts[$line['account_id']];abort_unless($account->root_type==='Asset'&&in_array($account->account_type,['Cash','Bank']),422,'Contra transfers require Cash or Bank accounts in this company.');}
            abort_unless(count(array_unique(array_column($lines,'account_id')))===2,422,'Source and destination accounts must be different.');
            return;
        }
        $settlements=0;
        foreach($lines as $line){
            $account=$accounts[$line['account_id']];
            $settlement = $accountType
                ? $account->root_type==='Asset' && $account->account_type===$accountType
                : ($receipt ? $line['debit_minor']>0 : $line['credit_minor']>0);
            if($settlement){
                $settlements++;
                abort_unless(in_array($account->root_type,['Asset','Liability']),422,'Use an asset or liability ledger for settlement.');
            }else{
                abort_if(in_array($account->account_type,['Cash','Bank']),422,'Use a contra voucher for cash/bank transfers.');
                if (in_array($account->account_type,['Receivable','Payable'],true)) {
                    abort_unless($accountType && $account->account_type===($receipt?'Receivable':'Payable'),422,'Receipts require a customer account; payments require a supplier account.');
                }
                if(!$accountType)abort_unless($account->root_type===($receipt?'Income':'Expense'),422,'Select '.($receipt?'Income':'Expense').' accounts for detail lines.');
            }
            $debitSide=$receipt?$settlement:!$settlement;
            abort_unless(($debitSide?$line['debit_minor']:$line['credit_minor'])>0,422,'The voucher debit/credit direction is incorrect.');
        }
        abort_unless($settlements===1,422,'A voucher must contain exactly one settlement account line.');
    }

    // Call inside the company-locked transaction so concurrent postings cannot overspend.
    public static function requireCashFunds(int $company, string $kind, string $date, array $lines): void
    {
        if (!in_array($kind,['cash_payment','bank_payment','expense','contra'])) return;
        $cashIds = DB::table('accounting_accounts')->where('company_id', $company)
            ->where('root_type', 'Asset')->whereIn('account_type', ['Cash','Bank'])->pluck('id')->all();
        foreach ($lines as $line) {
            if (! in_array($line['account_id'], $cashIds, true)) continue;
            $account=DB::table('accounting_accounts')->find($line['account_id']);
            if($account->currency){
                $foreignBalance=(int)DB::table('accounting_journal_lines as l')->join('accounting_journals as j','j.id','=','l.journal_id')->where('l.company_id',$company)->where('j.company_id',$company)->where('l.account_id',$account->id)->whereIn('j.status',['posted','reversed'])->where('j.posting_date','<=',$date)->selectRaw('COALESCE(SUM(COALESCE(l.foreign_debit_minor,0)-COALESCE(l.foreign_credit_minor,0)),0) as balance')->value('balance');
                abort_if(($line['foreign_credit_minor']??0)>$foreignBalance,422,'Insufficient '.$account->currency.' balance. Available: '.self::money($foreignBalance).'.');
            }
            $balance = (int) DB::table('accounting_journal_lines as l')
                ->join('accounting_journals as j', 'j.id', '=', 'l.journal_id')
                ->where('j.company_id', $company)->where('l.company_id', $company)
                ->where('l.account_id', $line['account_id'])->whereIn('j.status', ['posted', 'reversed'])
                ->where('j.posting_date', '<=', $date)
                ->selectRaw('COALESCE(SUM(l.debit_minor - l.credit_minor), 0) as balance')->value('balance');
            $currency = self::book($company)->currency;
            abort_if($line['credit_minor'] > $balance, 422,
                'Insufficient '.($kind==='cash_payment'?'cash':'cash/bank').' balance on '.$date.'. Available: '.$currency.' '.self::money($balance).
                '. Payment: '.$currency.' '.self::money($line['credit_minor']).'.');
        }
    }

    public static function document(int $company, int $id): array
    {
        $row = DB::table('accounting_journals')->where('company_id', $company)->where('id', $id)->first();
        abort_unless($row, 404);
        $lines = DB::table('accounting_journal_lines as l')->join('accounting_accounts as a', 'a.id', '=', 'l.account_id')->where('l.journal_id', $id)->orderBy('l.position')->get(['l.*', 'a.code as account_code', 'a.name as account_name']);
        $row->lines = $lines->map(fn ($l) => array_merge((array) $l, ['debit' => self::money($l->foreign_debit_minor??$l->debit_minor), 'credit' => self::money($l->foreign_credit_minor??$l->credit_minor),'base_debit'=>self::money($l->debit_minor),'base_credit'=>self::money($l->credit_minor)]));
        $row->imprest = ImprestFunds::movement($id);
        $row->custody = CashCustody::transfer($id);
        $row->currency=$row->currency??self::book($company)->currency;
        $row->approval_exempt = ApprovalFlow::directPosting(request(),$company,'journal',$id);
        $row->approval = ApprovalFlow::approval($company,'journal',$id);
        $row->total = self::money((int) $lines->sum('debit_minor'));
        $row->source_document=null;
        foreach(['invoice'=>'accounting_invoices','payment'=>'accounting_payments'] as $type=>$table){
            $source=DB::table($table)->where('company_id',$company)->where('journal_id',$id)->first();
            if($source){$row->source_document=['type'=>$type,'id'=>$source->id,'number'=>$source->number??('Payment #'.$source->id)];break;}
        }
        $row->marked_red=(bool)DB::table('accounting_voucher_marks')->where('company_id',$company)->where('journal_id',$id)->value('marked');
        $row->reversal_id = DB::table('accounting_journals')->where('reversal_of', $id)->value('id');

        return (array) $row;
    }

    public static function post(Request $r, int $company, object $journal): void
    {
        AdminRecordHistory::assertLive('journal',$company,$journal->id);
        abort_unless($journal->status === 'draft', 409, 'Only a draft can be posted.');
        CashCustody::guardPost($journal);
        PaymentProofs::requireCurrent($journal);
        ImprestFunds::guardPost($company, $journal);
        self::checkDate(self::book($company), $journal->posting_date, false, $r);
        $lines = DB::table('accounting_journal_lines')->where('journal_id', $journal->id)->get()->map(fn ($l) => ['account_id' => $l->account_id, 'debit' => self::money($l->debit_minor), 'credit' => self::money($l->credit_minor), 'description' => $l->description, 'party_id'=>$l->party_id])->all();
        $validated = self::lines($company, $lines, in_array($journal->kind, array_merge(['general','opening','reversal'], array_keys(VoucherTypes::TYPES)), true));
        $originalLines=DB::table('accounting_journal_lines')->where('journal_id',$journal->id)->get();
        foreach($originalLines as $line){$a=DB::table('accounting_accounts')->find($line->account_id);Currency::account($a,$line->currency??self::book($company)->currency,$company);}
        Currency::checkOutflows($company,$originalLines->map(fn($l)=>(array)$l)->all(),$journal->posting_date);
        self::validateCashVoucher($company, $journal->kind, $validated, $journal->voucher_person ?? null);
        self::requireCashFunds($company, $journal->kind, $journal->posting_date, $originalLines->map(fn($l)=>(array)$l)->all());
        DB::table('accounting_journals')->where('id', $journal->id)->update(['status' => 'posted', 'posted_by' => $r->user()?->id, 'posted_at' => now(), 'version' => $journal->version + 1, 'updated_at' => now()]);
        AccountingAccess::audit($r, $company, 'Journal posted', $journal->number);
    }
    public static function requireManual(int $company, int $id): void
    {
        abort_if(DB::table('accounting_invoices')->where('company_id', $company)->where('journal_id', $id)->exists() || DB::table('accounting_payments')->where('company_id', $company)->where('journal_id', $id)->exists(), 422, 'Manage this journal through its original invoice or payment.');
    }

    public static function reverse(Request $r, int $company, int $id, array $v): int
    {
            $original = DB::table('accounting_journals')->where('company_id', $company)->where('id', $id)->first();
            abort_unless($original, 404);
            abort_unless($original->status === 'posted' && ! $original->reversal_of, 409, 'Only an original posted entry can be reversed once.');
            abort_unless($original->version === (int) $v['version'], 409, 'This journal changed. Reopen it before reversing.');
            self::checkDate(self::book($company), $v['posting_date'], false, $r);
            abort_if(!self::dateOverride($r) && $v['posting_date'] < $original->posting_date, 422, 'A reversal cannot be dated before the original entry.');
            ImprestFunds::guardReverse($company, $id, $v['posting_date']);
            if ($custody = CashCustody::transfer($id)) abort_if(CashCustody::balance($custody->destination_account_id, $v['posting_date']) < $custody->amount_minor, 422, 'The receiving cash account has insufficient funds to reverse this custody transfer.');
            $rid = DB::table('accounting_journals')->insertGetId(['company_id' => $company, 'request_key' => (string) \Illuminate\Support\Str::uuid(), 'number' => VoucherNumber::next($company,'JV'), 'posting_date' => $v['posting_date'], 'currency'=>$original->currency,'exchange_rate'=>$original->exchange_rate,'kind' => 'reversal', 'remarks' => 'Reversal of '.$original->number.': '.trim($v['reason']), 'reversal_of' => $id, 'reversal_reason' => trim($v['reason']), 'created_by' => $r->user()?->id, 'created_at' => now(), 'updated_at' => now()]);
            $lines = DB::table('accounting_journal_lines')->where('journal_id', $id)->get();
            foreach ($lines as $l) {
                DB::table('accounting_journal_lines')->insert(['company_id' => $company, 'journal_id' => $rid, 'account_id' => $l->account_id, 'position' => $l->position, 'debit_minor' => $l->credit_minor, 'credit_minor' => $l->debit_minor, 'description' => $l->description, 'party_id' => $l->party_id,'currency'=>$l->currency,'exchange_rate'=>$l->exchange_rate,'foreign_debit_minor'=>$l->foreign_credit_minor,'foreign_credit_minor'=>$l->foreign_debit_minor]);
            }
            // A reversal must remain possible after a ledger account has been deactivated.
            DB::table('accounting_journals')->where('id', $rid)->update(['status' => 'posted', 'posted_by' => $r->user()?->id, 'posted_at' => now(), 'version' => 2, 'updated_at' => now()]);
            DB::table('accounting_journals')->where('id', $id)->update(['status' => 'reversed', 'version' => $original->version + 1, 'updated_at' => now()]);
            AccountingAccess::audit($r, $company, 'Journal reversed', $original->number, ['reason' => trim($v['reason']), 'reversal_id' => $rid]);

            return $rid;
    }
}
