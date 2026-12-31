<?php
namespace App\Modules\Accounting\Services;
use Dompdf\{Dompdf,Options};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class ReportPdf {
 public static function download(Request $r,int $company,string $report,array $headings,$rows){
  if($report==='ledger' && $r->attributes->has('accounting_ledger_statement'))return LedgerStatementPdf::download($r,$company,$r->attributes->get('accounting_ledger_statement'));
  $options=new Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('defaultFont','DejaVu Sans');
  $pdf=new Dompdf($options);
  $name=DB::table('communication_companies')->where('id',$company)->value('name');
  $requested=(string)$r->input('report',$report);
  $title=match($requested){'profit-accrual'=>'Profit and Loss - Accrual basis','profit-cash'=>'Profit and Loss - Cash basis','profit'=>'Profit and Loss','trial'=>'Trial Balance','balance'=>'Balance Sheet','ledger'=>'General Ledger','cashflow'=>'Cash Flow Statement','receivables'=>'Accounts Receivable','payables'=>'Accounts Payable',default=>ucwords(str_replace('-',' ',$requested))};
  $pdf->loadHtml(view('accounting.report-pdf',['chartTree'=>$r->attributes->get('accounting_chart_tree'),'companyName'=>$name,'title'=>$title,'headings'=>$headings,'rows'=>$rows,'currency'=>Ledger::book($company)->currency,'from'=>$r->input('from'),'to'=>$r->input('to'),'basis'=>$r->input('basis'),'trialColumns'=>$r->input('trial_columns'),'totals'=>$r->attributes->get('accounting_report_totals',[]),'summary'=>$r->attributes->get('accounting_report_summary',[]),'generated'=>now()->setTimezone('Asia/Karachi')->format('d/m/Y h:i A').' PKT'])->render());
  $pdf->setPaper('a4','portrait');$pdf->render();
  $canvas=$pdf->getCanvas();$canvas->page_text(36,$canvas->get_height()-24,'Judibas Accounting | Page {PAGE_NUM} of {PAGE_COUNT}',$pdf->getFontMetrics()->getFont('DejaVu Sans'),8,[0.4,0.4,0.4]);
  return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="accounting-'.preg_replace('/[^a-z0-9-]/i','-',$report).'.pdf"','Cache-Control'=>'private, no-store']);
 }
}
