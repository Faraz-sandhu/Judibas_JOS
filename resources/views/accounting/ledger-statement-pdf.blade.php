<!doctype html>
<html lang="en"><head><meta charset="utf-8"><style>
@page{size:A4 landscape;margin:220pt 26pt 36pt}
body{font-family:DejaVu Sans,sans-serif;font-size:8pt;line-height:1.3;color:#202020}
table{border-collapse:collapse;width:100%;table-layout:fixed}
.statement-header{position:fixed;top:-198pt;left:0;right:0;height:170pt}
.masthead{border-bottom:1pt solid #333;margin-bottom:10pt}
.masthead td{padding:0 0 7pt;vertical-align:bottom}
.company{width:60%;font-family:DejaVu Serif,serif;font-weight:bold;font-size:19pt;line-height:1.15;word-wrap:break-word}
.title{width:40%;font-family:DejaVu Serif,serif;font-weight:bold;font-size:18pt;text-align:right}
.meta-columns td{vertical-align:top;padding:0}.meta-left{width:61%;padding-right:14pt!important}.meta-right{width:39%}
.details th,.details td{font-size:8pt;text-align:left;vertical-align:top;padding:2.6pt 0;line-height:1.3;word-wrap:break-word}
.details th{width:36%;font-weight:bold}.meta-right .details th{width:47%}.details .balance{font-weight:bold;white-space:nowrap}
.details .page-slot{height:11pt}.address{max-height:26pt}.muted{color:#666}
h2{font-size:11pt;margin:0 0 7pt;font-weight:bold}
.transactions thead{display:table-header-group}.transactions tr{page-break-inside:avoid}
.transactions th,.transactions td{border-bottom:.5pt solid #b4b4b4;padding:5pt 4pt;vertical-align:top;word-wrap:break-word}
.transactions th{background:#ededeb;border-top:.8pt solid #666;font-size:7pt;text-align:left;font-weight:bold}
.transactions td{font-size:7.5pt}.transactions tbody tr:nth-child(even){background:#fafafa}
.number{text-align:right!important;white-space:nowrap}.side{font-size:7pt;margin-left:3pt}.note{font-size:6.5pt;color:#666;line-height:1.25;margin-top:2pt}
.totals td{border-top:1pt solid #555;border-bottom:1pt solid #555;font-weight:bold;padding-top:7pt;padding-bottom:7pt}
.ending{width:100%;margin-top:14pt;font-size:7pt;color:#555}.ending td{vertical-align:top}.ending .end{text-align:right}
</style></head><body>
@php
    $money=fn($minor)=>number_format(abs((int)$minor)/100,2);
    $side=fn($minor)=>(int)$minor<0?'Cr':'Dr';
@endphp
<div class="statement-header">
    <table class="masthead"><tr><td class="company">{{ $companyName }}</td><td class="title">Statement of Account</td></tr></table>
    <table class="meta-columns"><tr><td class="meta-left">
        <table class="details">
            <tr><th>Statement Period</th><td>{{ strtoupper($from) }} &nbsp; To &nbsp; {{ strtoupper($to) }}</td></tr>
            <tr><th>Account Title</th><td>{{ $accountTitle }}</td></tr>
            <tr><th>Account Number</th><td>{{ $accountNumber }}</td></tr>
            <tr><th>Account Type</th><td>{{ $accountType }}</td></tr>
            <tr><th>A/C Opening Date</th><td>{{ $accountOpened ? strtoupper($accountOpened) : '—' }}</td></tr>
            <tr><th>Address</th><td class="address">{{ $address ?: '—' }}</td></tr>
            <tr><th>Tel.</th><td>{{ $phone ?: '—' }}</td></tr>
        </table>
    </td><td class="meta-right">
        <table class="details">
            <tr><th>Page Number</th><td class="page-slot">&nbsp;</td></tr>
            <tr><th>Currency</th><td>{{ $currencyLabel }}</td></tr>
            <tr><th>Print Date &amp; Time</th><td>{{ $generated }}</td></tr>
            <tr><th>Printed By</th><td>{{ $printedBy }}</td></tr>
            <tr><th>Closing Balance</th><td class="balance">{{ $money($closing_minor) }} &nbsp; {{ $side($closing_minor) }}</td></tr>
            <tr><th>As On</th><td>{{ strtoupper($to) }}</td></tr>
            <tr><th>Opening Balance</th><td class="balance">{{ $money($opening_minor) }} &nbsp; {{ $side($opening_minor) }}</td></tr>
            <tr><th>As Of</th><td>{{ strtoupper($from) }}</td></tr>
        </table>
    </td></tr></table>
</div>
<h2>Transaction Details</h2>
<table class="transactions">
    <colgroup><col style="width:8%"><col style="width:5%"><col style="width:14%"><col style="width:12%"><col style="width:28%"><col style="width:10%"><col style="width:10%"><col style="width:13%"></colgroup>
    <thead><tr><th style="width:8%">Date</th><th style="width:5%">V.T</th><th style="width:14%">Voucher #</th><th style="width:12%">Ref Num</th><th style="width:28%">Particulars / Narration</th><th class="number" style="width:10%">Debit</th><th class="number" style="width:10%">Credit</th><th class="number" style="width:13%">Balance</th></tr></thead>
    <tbody>
    @forelse($entries as $entry)
        @php
            $type=\App\Modules\Accounting\Services\VoucherTypes::TYPES[$entry->kind][0] ?? match($entry->kind){'general'=>'JV','opening'=>'OB','reversal'=>'REV',default=>strtoupper($entry->kind)};
        @endphp
        <tr>
            <td>{{ \Carbon\Carbon::parse($entry->posting_date)->format('d-m-y') }}</td>
            <td>{{ $type }}</td><td>{{ $entry->number }}</td><td>{{ $entry->reference ?: '—' }}</td>
            <td>{{ $entry->remarks ?: ($entry->line_description ?: '—') }}
                @if($entry->remarks && $entry->line_description && $entry->line_description !== $entry->remarks)<div class="note">{{ $entry->line_description }}</div>@endif
                @if(!$account)<div class="note">{{ $entry->code }} · {{ $entry->name }}</div>@endif
                @if($entry->currency && $entry->currency !== $currency)<div class="note">{{ $entry->currency }}: {{ $money($entry->foreign_debit_minor ?? 0) }} Dr / {{ $money($entry->foreign_credit_minor ?? 0) }} Cr · Rate {{ $entry->exchange_rate }}</div>@endif
            </td>
            <td class="number">{{ $money($entry->debit_minor) }}</td><td class="number">{{ $money($entry->credit_minor) }}</td>
            <td class="number">{{ $money($entry->balance_minor) }} <span class="side">{{ $side($entry->balance_minor) }}</span></td>
        </tr>
    @empty
        <tr><td colspan="8">No posted transactions in the selected period.</td></tr>
    @endforelse
    </tbody>
</table>
<table class="transactions"><colgroup><col style="width:67%"><col style="width:10%"><col style="width:10%"><col style="width:13%"></colgroup><tbody>
    <tr class="totals"><td style="width:67%">Total {{ count($entries) }} transaction line(s) in the selected date range</td><td class="number" style="width:10%">{{ $money($debit_minor) }}</td><td class="number" style="width:10%">{{ $money($credit_minor) }}</td><td class="number" style="width:13%">{{ $money($closing_minor) }} <span class="side">{{ $side($closing_minor) }}</span></td></tr>
</tbody></table>
<table class="ending"><tr><td>System-generated statement. No signature required.</td><td class="end">End of Statement</td></tr></table>
</body></html>
