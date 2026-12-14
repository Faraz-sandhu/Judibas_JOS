<?php
namespace App\Modules\Accounting\Http\Controllers;
use App\Modules\Accounting\Services\{AccountingAccess as Access,Ledger,Permissions,AdminRecordHistory,PaymentProofs};
use App\Services\PlatformAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
class VoucherToolsController {
 private function document(Request $r,int $id):array{
  $company=(int)$r->validate(['company_id'=>'required|integer'])['company_id'];Access::company($r,$company);
  \App\Modules\Accounting\Services\ImprestFunds::authorizeJournal($r,$company,$id);
  $j=Ledger::document($company,$id);Permissions::require($r,Permissions::journalGroup($j['kind']).'.view');return $j;
 }
 public function mark(Request $r,int $id){
  abort_unless(PlatformAccess::super($r),403);$v=$r->validate(['marked'=>'required|boolean','version'=>'required|integer']);
  return DB::transaction(function()use($r,$id,$v){$company=(int)$r->input('company_id');Ledger::lock($company);$j=$this->document($r,$id);AdminRecordHistory::assertLive('journal',$company,$id);abort_unless($j['version']===$v['version'],409,'Reopen the changed voucher.');
   DB::table('accounting_voucher_marks')->updateOrInsert(['company_id'=>$company,'journal_id'=>$id],['marked'=>$v['marked'],'updated_at'=>now(),'created_at'=>now()]);
   Access::audit($r,$company,$v['marked']?'Voucher marked red':'Voucher red mark removed',$j['number'],['journal_id'=>$id]);return ['marked'=>$v['marked'],'message'=>$v['marked']?'Voucher marked red.':'Red mark removed.'];});
 }
 public function logs(Request $r,int $id){
  $j=$this->document($r,$id);$r->validate(['page'=>'nullable|integer|min:1']);
  $audits=DB::table('accounting_audits')->where('company_id',$j['company_id'])->where(function($q)use($j,$id){$q->whereIn('subject',[$j['number'],'Journal #'.$id])->orWhereRaw("details->>'journal_id' = ?",[(string)$id]);})->selectRaw("'audit-' || id as id, actor_name, action, subject, created_at, details::jsonb as details");
  $approvals=DB::table('accounting_approval_events as e')->join('accounting_approvals as a','a.id','=','e.approval_id')->where('a.company_id',$j['company_id'])->where('a.document_type','journal')->where('a.document_id',$id)->selectRaw("'approval-' || e.id as id, e.actor_name, 'Approval: ' || replace(e.action,'_',' ') as action, ? as subject, e.created_at, jsonb_build_object('reason',e.note) as details",[$j['number']]);
  return DB::query()->fromSub($audits->unionAll($approvals),'activity')->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->through(function($entry){$entry->details=json_decode($entry->details,true);return $entry;});
 }
 public function bulkPrint(Request $r){
   if($r->has('ids_json')){$r->validate(['ids_json'=>'required|string|max:20000']);$r->merge(['ids'=>json_decode($r->input('ids_json'),true)]);}
  $v=$r->validate(['company_id'=>'required|integer','ids'=>'required|array|min:1|max:1000','ids.*'=>'integer|distinct']);$company=(int)$v['company_id'];Access::company($r,$company);
  return DB::transaction(function()use($r,$v,$company){$journals=[];foreach($v['ids'] as $id){$j=$this->document($r,(int)$id);Permissions::require($r,Permissions::journalGroup($j['kind']).'.print');AdminRecordHistory::assertLive('journal',$company,(int)$id);$journals[]=$j;Access::audit($r,$company,'Voucher bulk print opened',$j['number'],['journal_id'=>$id]);}
   return response()->view('accounting.bulk-vouchers',['journals'=>$journals,'company'=>DB::table('communication_companies')->find($company),'book'=>Ledger::book($company)])->header('Cache-Control','private, no-store');});
 }
 public function correct(Request $r,int $id){
  abort_unless(PlatformAccess::super($r),403);$v=$r->validate(['company_id'=>'required|integer','version'=>'required|integer','reason'=>'required|string|min:5|max:2000','lines_json'=>'required|json','payment_proof'=>'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,pdf']);$company=(int)$v['company_id'];Access::company($r,$company);$stored=[];
  try{return DB::transaction(function()use($r,$v,$company,$id,&$stored){Ledger::lock($company);$old=$this->document($r,$id);Ledger::requireManual($company,$id);AdminRecordHistory::assertLive('journal',$company,$id);
   abort_unless($old['status']==='posted'&&!$old['reversal_of'],422,'Only an original posted voucher can be corrected here.');abort_unless($old['version']===$v['version'],409,'This voucher changed. Reopen it.');
   abort_if($old['imprest']||$old['custody'],422,'Use the dedicated fund or custody screen for this linked voucher.');
   $snapshot=$old;
   if(DB::getDriverName()==='pgsql')DB::select("SELECT set_config('judibas.edit_journal_id', ?, true)",[(string)$id]);
   DB::table('accounting_journals')->where('company_id',$company)->where('id',$id)->update(['status'=>'draft']);
   $r->merge(['id'=>$id,'request_key'=>$old['request_key'],'kind'=>$old['kind'],'lines'=>json_decode($v['lines_json'],true),'currency'=>$old['currency'],'exchange_rate'=>$old['exchange_rate']]);$r->attributes->set('accounting_same_voucher_edit',true);
   $saved=app(JournalController::class)->save($r);$j=DB::table('accounting_journals')->where('company_id',$company)->where('id',$id)->first();
   if($r->hasFile('payment_proof')){$r->merge(['version'=>$j->version]);app(PaymentProofController::class)->store($r,$id);$stored=DB::table('accounting_payment_proofs')->where('journal_id',$id)->where('document_version',$j->version)->pluck('path')->all();}
   Ledger::post($r,$company,$j);
   if(DB::getDriverName()==='pgsql')DB::select("SELECT set_config('judibas.edit_journal_id','',true)");
   DB::table('accounting_admin_record_history')->insert(['company_id'=>$company,'record_type'=>'journal','record_id'=>$id,'action'=>'edit','actor_id'=>$r->user()?->id,'reason'=>$v['reason'],'snapshot'=>json_encode($snapshot),'created_at'=>now()]);
   Access::audit($r,$company,'Voucher corrected',$old['number'],['journal_id'=>$id,'reason'=>$v['reason'],'previous'=>$snapshot,'current'=>Ledger::document($company,$id)]);
   return ['message'=>'Voucher updated with the same number. Balances recalculated.','journal'=>Ledger::document($company,$id),'id'=>$id];
  });}catch(\Throwable $e){foreach($stored as $path)Storage::disk('local')->delete($path);throw $e;}
 }
}
