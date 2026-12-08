<?php
namespace App\Modules\Accounting\Http\Controllers;
use App\Modules\Accounting\Services\{AccountingAccess as Access,Ledger};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class BudgetController {
 private function scope(Request $r,string $permission):array {
  $v=$r->validate(['company_id'=>'required|integer','from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from']);
  Access::company($r,(int)$v['company_id'],$permission);return $v;
 }
 public function index(Request $r){
  $v=$this->scope($r,'budget.view');$company=(int)$v['company_id'];$book=Ledger::book($company);
  $accounts=DB::table('accounting_accounts')->where('company_id',$company)->orderBy('code')->get();
  $budget=DB::table('accounting_budgets')->where('company_id',$company)->where('from_date',$v['from'])->where('to_date',$v['to'])->first();
  $estimates=json_decode($budget->estimates??'{}',true)?:[];
  $actual=DB::table('accounting_journal_lines as l')->join('accounting_journals as j','j.id','=','l.journal_id')->where('l.company_id',$company)->where('j.company_id',$company)->whereIn('j.status',['posted','reversed'])->whereBetween('j.posting_date',[$v['from'],$v['to']])->groupBy('l.account_id')->selectRaw('l.account_id,SUM(l.debit_minor-l.credit_minor) as amount')->pluck('amount','account_id');
  $byId=$accounts->keyBy('id');$totals=[];$estimatedTotal=$actualTotal=0;
  foreach($accounts as $a){if($a->is_group)continue;$estimated=(int)($estimates[$a->id]??0);$spent=(int)($actual[$a->id]??0)*(in_array($a->root_type,['Liability','Equity','Income'],true)?-1:1);if($a->root_type==='Expense'){$estimatedTotal+=$estimated;$actualTotal+=$spent;}$node=$a;$seen=[];while($node&&!isset($seen[$node->id])){$seen[$node->id]=true;$totals[$node->id][0]=($totals[$node->id][0]??0)+$estimated;$totals[$node->id][1]=($totals[$node->id][1]??0)+$spent;$node=$byId->get($node->parent_id);}}
  return ['version'=>$budget->version??0,'currency'=>$book->currency,'rows'=>$accounts->map(fn($a)=>(array)$a+['estimated'=>Ledger::money($totals[$a->id][0]??0),'actual'=>Ledger::money($totals[$a->id][1]??0),'remaining'=>Ledger::money(($totals[$a->id][0]??0)-($totals[$a->id][1]??0))]),'summary'=>['estimated'=>Ledger::money($estimatedTotal),'actual'=>Ledger::money($actualTotal),'remaining'=>Ledger::money($estimatedTotal-$actualTotal)]];
 }
 public function save(Request $r){
  $v=$this->scope($r,'budget.manage');$input=$r->validate(['version'=>'required|integer|min:0','lines'=>'present|array|max:10000','lines.*.account_id'=>'required|integer|distinct','lines.*.estimated'=>'required|numeric|min:0|max:9999999999.99']);$company=(int)$v['company_id'];
  DB::transaction(function()use($r,$v,$input,$company){Ledger::lock($company);$q=DB::table('accounting_budgets')->where('company_id',$company)->where('from_date',$v['from'])->where('to_date',$v['to']);$old=(clone $q)->lockForUpdate()->first();abort_unless((int)($old->version??0)===(int)$input['version'],409,'Budget changed. Reload before saving.');$accounts=DB::table('accounting_accounts')->where('company_id',$company)->where('is_group',false)->pluck('id')->all();$values=[];foreach($input['lines'] as $line){abort_unless(in_array((int)$line['account_id'],$accounts,true),422,'Select a ledger account in this company.');$values[$line['account_id']]=Ledger::minor((string)$line['estimated']);}$payload=['estimates'=>json_encode($values),'version'=>($old->version??0)+1,'updated_at'=>now()];if($old)$q->update($payload);else DB::table('accounting_budgets')->insert($payload+['company_id'=>$company,'from_date'=>$v['from'],'to_date'=>$v['to'],'created_at'=>now()]);Access::audit($r,$company,'Budget saved',$v['from'].' to '.$v['to']);});return ['message'=>'Budget saved.'];
 }
}
