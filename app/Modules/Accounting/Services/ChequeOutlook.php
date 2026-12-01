<?php

namespace App\Modules\Accounting\Services;

use Carbon\CarbonImmutable;

/** Read-only, as-of-date PDC schedule. It never posts or assumes overdue clearance. */
class ChequeOutlook
{
    public static function build(array $snapshot, string $asOf): array
    {
        $start = CarbonImmutable::parse($asOf);
        $end = $start->addDays(30)->toDateString();
        $soon = $start->addDays(7)->toDateString();
        $alerts = [];
        $schedule = [];
        $accounts = [];
        foreach ($snapshot as $id => $cheque) {
            $record = $cheque['record'] ?? [];
            $date = $record['cheque_date'] ?? null;
            $status = $cheque['status'];
            $outstanding = in_array($status, ['pending', 'deposited', 'clearing'], true);
            if($outstanding && !empty($record['bank_account_id'])) {
                $bank=(int)$record['bank_account_id'];$side=$cheque['direction']==='received'?'received':'issued';
                $accounts[$bank][$side]=($accounts[$bank][$side]??0)+(int)$cheque['amount_minor'];
            }
            if (!$date || (!$outstanding && $status !== 'bounced')) continue;
            $category = $status === 'bounced' ? 'bounced' : ($date < $asOf ? 'overdue' : ($date === $asOf ? 'today' : ($date <= $soon ? 'upcoming' : null)));
            if ($category) $alerts[] = ['id' => $id, 'category' => $category, 'date' => $date, 'number' => $record['cheque_number'] ?? (string)$id, 'direction' => $cheque['direction'], 'amount' => Ledger::money((int)$cheque['amount_minor']), 'status' => $status];
            // Start after the as-of date. Due-today/overdue items need explicit review.
            if ($outstanding && $date > $asOf && $date <= $end) {
                $key = $cheque['direction'] === 'received' ? 'inflow_minor' : 'outflow_minor';
                $schedule[$date][$key] = ($schedule[$date][$key] ?? 0) + (int)$cheque['amount_minor'];
            }
        }
        $priority = ['bounced' => 0, 'overdue' => 1, 'today' => 2, 'upcoming' => 3];
        usort($alerts, fn ($a, $b) => [$priority[$a['category']], $a['date'], $a['id']] <=> [$priority[$b['category']], $b['date'], $b['id']]);
        $counts = array_fill_keys(array_keys($priority), 0);
        foreach ($alerts as $alert) $counts[$alert['category']]++;
        $days = [];
        for ($day = 1; $day <= 30; $day++) {
            $date = $start->addDays($day)->toDateString();
            $days[] = ['date' => $date, 'inflow' => Ledger::money($schedule[$date]['inflow_minor'] ?? 0), 'outflow' => Ledger::money($schedule[$date]['outflow_minor'] ?? 0)];
        }
        $bankAmounts=[];foreach($accounts as $id=>$amounts)$bankAmounts[$id]=['issued'=>Ledger::money($amounts['issued']??0),'received'=>Ledger::money($amounts['received']??0)];
        return ['accounts'=>(object)$bankAmounts,'as_of' => $asOf, 'to' => $end, 'alert_counts' => $counts, 'alert_total' => count($alerts), 'alerts' => array_slice($alerts, 0, 12), 'days' => $days];
    }
}
