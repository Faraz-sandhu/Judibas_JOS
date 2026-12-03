<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Bulk voucher printing</title>
@foreach($journals as $journal)
@php
$template=isset(\App\Modules\Accounting\Services\VoucherTypes::TYPES[$journal['kind']])?'accounting.cash-voucher':'accounting.journal-print';
$html=view($template,compact('journal','company','book')+['autoPrint'=>false])->render();
preg_match_all('/<style[^>]*>(.*?)<\/style>/s',$html,$styles);
@endphp
@foreach($styles[0] as $style){!! $style !!}@endforeach
@endforeach
<style>.bulk-toolbar{position:sticky;top:0;padding:12px;background:#fff;z-index:5;display:flex;justify-content:space-between}.bulk-page{break-after:page;page-break-after:always}.bulk-page:last-child{break-after:auto;page-break-after:auto}.bulk-page .toolbar,.bulk-page button{display:none}.bulk-page .journal-sheet{margin:0 auto;box-shadow:none}@media print{.bulk-toolbar{display:none}.bulk-page{margin:0;padding:0}.bulk-page .journal-sheet{min-height:0}}</style></head><body><div class="bulk-toolbar"><strong>{{count($journals)}} vouchers &middot; {{$company->name}}</strong><button onclick="window.print()">Print all vouchers</button></div>
@foreach($journals as $journal)
@php
$template=isset(\App\Modules\Accounting\Services\VoucherTypes::TYPES[$journal['kind']])?'accounting.cash-voucher':'accounting.journal-print';
$html=view($template,compact('journal','company','book')+['autoPrint'=>false])->render();preg_match('/<body[^>]*>(.*?)<\/body>/s',$html,$content);
@endphp
<section class="bulk-page">{!! $content[1] ?? '' !!}</section>
@endforeach
</body></html>