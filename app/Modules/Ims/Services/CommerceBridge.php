<?php
namespace App\Modules\Ims\Services;
use App\Modules\Accounting\Services\{AccountingAccess,Ledger,AdminRecordHistory};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class CommerceBridge {
 public static function child(Request $r,array $body):Request{$child=Request::create('/ims/bridge','POST',$body);$child->setUserResolver($r->getUserResolver());$child->setLaravelSession($r->session());return $child;}
 public static function settings(int $c):?object{return DB::table('ims_accounting_settings')->where('company_id',$c)->where('enabled',true)->first();}
 public static function syncMaster(Request $r,int $c,string $kind,int $id):void {
  $settings=self::settings($c);if(!$settings)return;
  $row=DB::table('ims_'.$kind)->where('company_id',$c)->find($id);abort_unless($row,404);$link=DB::table('ims_master_links')->where('company_id',$c)->where('kind',$kind)->where('ims_id',$id)->first();
  if($kind==='items'){
   abort_if(strlen($row->sku)>50,422,'Accounting item codes support at most 50 characters.');
   $old=$link?DB::table('accounting_items')->where('company_id',$c)->find($link->accounting_id):null;
   abort_if($link&&!$old,409,'Linked Accounting item is missing. Review the mapping.');
   $values=['company_id'=>$c,'code'=>$row->sku,'name'=>$row->name,'unit'=>$row->unit,'kind'=>'product','description'=>mb_substr($row->description?:($row->category_path??''),0,250),'sale_rate'=>bcadd((string)$row->sale_price,'0',2),'purchase_rate'=>$old?Ledger::money($old->purchase_rate_minor):'0.00','sellable'=>true,'purchasable'=>true,'income_account_id'=>$settings->income_account_id,'expense_account_id'=>$settings->inventory_account_id,'active'=>$row->active];if($old)$values+=['id'=>$old->id,'version'=>$old->version];
   app(\App\Modules\Accounting\Http\Controllers\ItemController::class)->save(self::child($r,$values));$accounting=DB::table('accounting_items')->where('company_id',$c)->where('code',strtoupper(trim($row->sku)))->value('id');
  }elseif($kind==='parties'){
   $old=$link?DB::table('accounting_parties')->where('company_id',$c)->find($link->accounting_id):null;abort_if($link&&!$old,409,'Linked Accounting contact is missing.');
   $values=['company_id'=>$c,'kind'=>$row->kind,'name'=>$row->name,'email'=>$row->email,'active'=>$row->active];if($old)$values+=['id'=>$old->id,'version'=>$old->version];
   app(\App\Modules\Accounting\Http\Controllers\TradeController::class)->saveParty(self::child($r,$values));$accounting=$old?->id??DB::table('accounting_parties')->where('company_id',$c)->where('kind',$row->kind)->where('name',$row->name)->orderByDesc('id')->value('id');
  }else return;
  DB::table('ims_master_links')->updateOrInsert(['company_id'=>$c,'kind'=>$kind,'ims_id'=>$id],['accounting_id'=>$accounting,'updated_at'=>now(),'created_at'=>$link?->created_at??now()]);
 }
 public static function stockJournal(Request $r,int $c,int $document,?int $counter=null):?int {
  $settings=self::settings($c);if(!$settings)return null;$d=DB::table('ims_documents')->where('company_id',$c)->find($document);abort_unless($d,404);if($d->kind==='transfer')return null;
  if($old=DB::table('ims_stock_journals')->where('company_id',$c)->where('document_id',$document)->first())return $old->journal_id;
  $value=DB::table('ims_movements')->where('company_id',$c)->where('document_id',$document)->sum('value');$amount=bcadd(ltrim((string)$value,'-'),'0',2);if(bccomp($amount,'0',2)===0)return null;
  $counter??=match($d->kind){'opening'=>$settings->opening_account_id,'receipt'=>$settings->receipts_account_id,'issue'=>$settings->cogs_account_id,default=>$settings->adjustment_account_id};
  $in=bccomp((string)$value,'0',2)>0;$result=app(\App\Modules\Accounting\Http\Controllers\JournalController::class)->save(self::child($r,['company_id'=>$c,'request_key'=>(string)Str::uuid(),'kind'=>$d->kind==='opening'?'opening':'general','payment_method'=>'non_cash','posting_date'=>$d->posting_date,'reference'=>'IMS-ST-'.$document,'remarks'=>'Inventory '.$d->kind.' — '.$d->reason,'lines'=>[['account_id'=>$settings->inventory_account_id,'debit'=>$in?$amount:'0.00','credit'=>$in?'0.00':$amount,'description'=>'IMS stock value'],['account_id'=>$counter,'debit'=>$in?'0.00':$amount,'credit'=>$in?$amount:'0.00','description'=>'IMS '.$d->kind]] ]));
  $id=$result['journal']['id'];DB::table('ims_stock_journals')->insert(['company_id'=>$c,'document_id'=>$document,'journal_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);return $id;
 }
 public static function account(int $c,int $id,array $roots):object{$a=DB::table('accounting_accounts')->where('company_id',$c)->where('active',true)->where('is_group',false)->whereIn('root_type',$roots)->whereNotIn('id',AdminRecordHistory::removed('account',$c))->find($id);abort_unless($a&&!in_array($a->account_type,['Cash','Bank','Receivable','Payable']),422,'Choose an active non-cash ledger account from this company.');abort_if($a->currency&&$a->currency!==Ledger::book($c)->currency,422,'IMS stock mappings require the company base currency.');return $a;}
}
