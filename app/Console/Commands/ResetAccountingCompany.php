<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
class ResetAccountingCompany extends Command {
 protected $signature='accounting:reset-company {company : Exact company name} {--apply} {--confirm=} {--backup= : Full PostgreSQL custom-format backup file} {--allow-head-company : Explicitly allow a head-company reset with the usual backup and confirmation checks}';
 protected $description='Preview or reset one company accounting; preserve memberships and other products. Head-company resets require explicit opt-in.';
 public function handle():int {
  try {
   $company=DB::table('communication_companies')->where('name',$this->argument('company'))->first();
   if(!$company)throw new \RuntimeException('Company not found. Use its exact name.');
   if(in_array(mb_strtolower(trim($company->name)),['judibas goc','judibas','judibass'],true)&&!$this->option('allow-head-company'))throw new \RuntimeException('Judibas GOC/head-company reset requires --allow-head-company; backup and exact confirmation are still required when applying.');
   if(DB::getDriverName()!=='pgsql')throw new \RuntimeException('PostgreSQL required.');
   $id=(int)$company->id;
   $counts=[];foreach(['accounting_accounts','accounting_journals','accounting_invoices','accounting_payments','accounting_parties','accounting_books'] as $t)$counts[$t]=DB::table($t)->where('company_id',$id)->count();
   $this->table(['Company','ID','Table','Rows'],array_map(fn($t)=>[$company->name,$id,$t,$counts[$t]],array_keys($counts)));
   if(!$this->option('apply')){$this->info('Preview only. Company identity, users, product permissions and non-accounting stock stay intact.');return 0;}
   if($this->option('confirm')!==$company->name)throw new \RuntimeException('Pass --confirm with the exact company name.');
   $dump=$this->option('backup');if(!$dump||!is_readable($dump)||filesize($dump)<1024)throw new \RuntimeException('A readable full custom-format PostgreSQL backup is required.');
   $f=fopen($dump,'rb');$magic=fread($f,5);fclose($f);if($magic!=='PGDMP')throw new \RuntimeException('Expected pg_dump -Fc custom-format backup.');
   $this->info('Backup SHA256: '.hash_file('sha256',$dump));
   foreach(['ims_accounting_settings','ims_store_orders','ims_stock_journals','ims_receipt_bills'] as $linkedTable)if(\Illuminate\Support\Facades\Schema::hasTable($linkedTable)&&DB::table($linkedTable)->where('company_id',$id)->exists())throw new \RuntimeException('This company has IMS Accounting links. Review a coordinated stock/accounting reset first; no deletion performed.');
   DB::transaction(function()use($id,$company){
   // Stop competing Accounting writers while checking, snapshotting and resetting.
   DB::statement('SET LOCAL lock_timeout = \'10s\'');
   $lockTables=DB::select("select tablename from pg_tables where schemaname='public' and (tablename like 'accounting_%' or tablename='ims_accounting_invoices') order by tablename");
   foreach($lockTables as $t)DB::statement('LOCK TABLE "'.$t->tablename.'" IN SHARE ROW EXCLUSIVE MODE');
   if(DB::table('accounting_intercompany_orders')->where(fn($q)=>$q->where('seller_company_id',$id)->orWhere('buyer_company_id',$id))->exists()||DB::table('accounting_company_parties')->where('counterparty_company_id',$id)->where('company_id','!=',$id)->exists())throw new \RuntimeException('Intercompany records exist. Review counterpart company effects first; no deletion performed.');
$tables=array_map(fn($r)=>$r->tablename,DB::select("select tablename from pg_tables where schemaname='public' order by tablename"));
$scoped=[];foreach($tables as $table)if(str_starts_with($table,'accounting_')&&\Illuminate\Support\Facades\Schema::hasColumn($table,'company_id'))$scoped[]=$table;
if(in_array('ims_accounting_invoices',$tables,true))$scoped[]='ims_accounting_invoices';
$children=['accounting_approval_events'=>['approval_id','accounting_approvals'],'accounting_cheque_events'=>['cheque_id','accounting_cheques'],'accounting_imprest_movements'=>['fund_id','accounting_imprest_funds'],'accounting_notification_reads'=>['notification_id','accounting_activity_notifications']];
$backup=[];foreach($scoped as $table)$backup[$table]=DB::table($table)->where('company_id',$id)->get()->map(fn($r)=>(array)$r)->all();
foreach($children as $table=>[$key,$parent])$backup[$table]=DB::table($table)->whereIn($key,array_column($backup[$parent],'id'))->get()->map(fn($r)=>(array)$r)->all();
$path=storage_path('app/private/accounting-reset-backups');if(!is_dir($path))mkdir($path,0700,true);$file=$path.'/company-'.$id.'-'.date('Ymd-His').'.json';$json=json_encode(['company'=>(array)$company,'tables'=>$backup],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT);if(file_put_contents($file,$json)!==strlen($json))throw new \RuntimeException('Backup failed');
$before=$this->fingerprints($tables,$scoped,$children,$id,$backup);
$order=['ims_accounting_invoices','accounting_notification_reads','accounting_activity_notifications','accounting_approval_events','accounting_signed_copies','accounting_approvals','accounting_cheque_events','accounting_cheques','accounting_cash_custody_transfers','accounting_cash_custodians','accounting_imprest_movements','accounting_imprest_funds','accounting_cash_basis_review_lines','accounting_cash_basis_reviews','accounting_payment_requests','accounting_payment_proofs','accounting_voucher_marks','accounting_payments','accounting_invoices','accounting_journal_lines','accounting_journals','accounting_company_parties','accounting_items','accounting_parties','accounting_budgets','accounting_exchange_rates','accounting_admin_record_history','accounting_audits','accounting_books','accounting_accounts'];
$order=array_values(array_intersect($order,$tables));
if(array_diff($scoped,$order))throw new \RuntimeException('Unknown company tables: '.implode(',',array_diff($scoped,$order)));
(function()use($id,$order,$backup,$children,$before,$tables,$scoped){
 DB::table('communication_companies')->where('id',$id)->lockForUpdate()->first();
 // Refuse unexpected disabled triggers rather than changing their existing state.
 if(DB::selectOne("select count(*) as n from pg_trigger t join pg_class c on c.oid=t.tgrelid join pg_namespace n on n.oid=c.relnamespace where n.nspname='public' and not t.tgisinternal and t.tgenabled <> 'O' and c.relname like 'accounting_%'")->n)throw new \RuntimeException('Unexpected disabled Accounting triggers; review before reset.');
 // Transactional DDL: a failure restores all trigger states and rows.
 foreach($order as $t)DB::statement('ALTER TABLE "'.$t.'" DISABLE TRIGGER USER');
 DB::table('accounting_approvals')->where('company_id',$id)->update(['verified_copy_id'=>null]);
 foreach($order as $t){if(isset($children[$t])){[$key,$parent]=$children[$t];DB::table($t)->whereIn($key,array_column($backup[$parent],'id'))->delete();}else DB::table($t)->where('company_id',$id)->delete();}
 foreach($order as $t)DB::statement('ALTER TABLE "'.$t.'" ENABLE TRIGGER USER');
 $r=Request::create('/accounting/api/initialize','POST',['company_id'=>$id]);$session=app('session')->driver();$session->put('judibas_admin',true);$r->setLaravelSession($session);app(\App\Modules\Accounting\Http\Controllers\ChartOfAccountsController::class)->initialize($r);
 $after=$this->fingerprints($tables,$scoped,$children,$id,$backup);if($before!==$after)throw new \RuntimeException('Non-target data changed; rollback');
 if(DB::table('accounting_books')->where('company_id',$id)->exists()||DB::table('accounting_journals')->where('company_id',$id)->exists())throw new \RuntimeException('Reset validation failed');
})();
$this->line(json_encode(['company'=>$company->name,'backup'=>$file,'deleted_counts'=>array_map('count',$backup),'default_accounts'=>DB::table('accounting_accounts')->where('company_id',$id)->count(),'books_setup_required'=>true,'all_non_target_tables_unchanged'=>true],JSON_PRETTY_PRINT));

   });
   return 0;
  }catch(\Throwable $e){$this->error($e->getMessage());return 1;}
 }
private function fingerprints(array $tables,array $scoped,array $children,int $id,array $backup):array {$out=[];foreach($tables as $t){$where=in_array($t,$scoped)?' WHERE company_id IS DISTINCT FROM '.$id:'';if(isset($children[$t])){$ids=array_column($backup[$t],'id');if($t==='accounting_notification_reads'){$ids=array_column($backup[$t],'notification_id');$where=$ids?' WHERE notification_id NOT IN ('.implode(',',$ids).')':'';}else $where=$ids?' WHERE id NOT IN ('.implode(',',$ids).')':'';}$out[$t]=DB::selectOne('SELECT count(*) as n,md5(COALESCE(string_agg(to_jsonb(x)::text,\'\' ORDER BY to_jsonb(x)::text),\'\')) as hash FROM "'.$t.'" x'.$where);}return json_decode(json_encode($out),true);}
}
