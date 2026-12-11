<?php
namespace App\Modules\Ims\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class Stock {
 public static function record(int $company,array $v,?int $actor):int {
  return DB::transaction(function()use($company,$v,$actor){
   // A company lock serializes valuation and prevents simultaneous overselling.
   DB::table('communication_companies')->where('id',$company)->lockForUpdate()->first();
   $old=DB::table('ims_documents')->where('company_id',$company)->where('request_key',$v['request_key'])->first();
   if($old)return (int)$old->id;
   $latest=DB::table('ims_documents')->where('company_id',$company)->max('posting_date');
   if($latest&&$v['posting_date']<$latest)self::error('Use a date on or after the latest stock movement to preserve stock valuation.');
   foreach(array_filter([$v['warehouse_id'],$v['destination_id']??null]) as $warehouse)self::master('warehouses',$company,$warehouse);
   if($v['kind']==='transfer'&&(int)($v['destination_id']??0)===(int)$v['warehouse_id'])self::error('Choose a different destination warehouse.');
   $order=null;
   if(!empty($v['order_id'])){$order=DB::table('ims_orders')->where('company_id',$company)->where('id',$v['order_id'])->lockForUpdate()->first();if(!$order||$order->status!=='open'||$v['kind']!=='receipt')self::error('Select an open purchase order for receiving.');}
   $id=DB::table('ims_documents')->insertGetId(['company_id'=>$company,'request_key'=>$v['request_key'],'kind'=>$v['kind'],'posting_date'=>$v['posting_date'],'warehouse_id'=>$v['warehouse_id'],'destination_id'=>$v['kind']==='transfer'?$v['destination_id']:null,'order_id'=>$v['order_id']??null,'reference'=>$v['reference']??null,'reason'=>$v['reason'],'created_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
   foreach($v['lines'] as $line){
    self::master('items',$company,$line['item_id']);$quantity=bcadd((string)$line['quantity'],'0',3);
    if($v['kind']==='opening'&&DB::table('ims_movements')->where('company_id',$company)->where('warehouse_id',$v['warehouse_id'])->where('item_id',$line['item_id'])->exists())self::error('Opening stock already has movement history. Use an adjustment with a reason.');
    if($order){$ol=DB::table('ims_order_lines')->where('order_id',$order->id)->where('item_id',$line['item_id'])->first();if(!$ol||bccomp(bcadd($ol->received,$quantity,3),$ol->quantity,3)>0)self::error('Receipt exceeds the outstanding purchase order quantity.');$line['unit_cost']=$ol->unit_cost;DB::table('ims_order_lines')->where('id',$ol->id)->update(['received'=>bcadd($ol->received,$quantity,3)]);}
    $b=self::balance($company,$v['warehouse_id'],$line['item_id']);
    $out=in_array($v['kind'],['issue','transfer','adjustment_out']);
    if($out){if(bccomp($b->quantity,$quantity,3)<0)self::error('Insufficient stock. Negative inventory is not permitted.');$cost=bccomp($quantity,$b->quantity,3)===0?$b->value:bcmul(bcdiv($b->value,$b->quantity,10),$quantity,2);}
    else $cost=isset($line['return_value'])?bcadd((string)$line['return_value'],'0',2):bcmul((string)($line['unit_cost']??'0'),$quantity,2);
    self::move($company,$id,$b,$out?bcsub('0',$quantity,3):$quantity,$out?bcsub('0',$cost,2):$cost);
    if($v['kind']==='transfer')self::move($company,$id,self::balance($company,$v['destination_id'],$line['item_id']),$quantity,$cost);
   }
   if($order&&!DB::table('ims_order_lines')->where('order_id',$order->id)->whereColumn('received','<','quantity')->exists())DB::table('ims_orders')->where('id',$order->id)->update(['status'=>'received','updated_at'=>now()]);
   return $id;
  });
 }
 private static function master(string $table,int $company,int $id):void {if(!DB::table('ims_'.$table)->where('company_id',$company)->where('id',$id)->where('active',true)->exists())self::error('Choose an active item or warehouse from this company.');}
 private static function balance(int $company,int $warehouse,int $item):object {DB::table('ims_balances')->insertOrIgnore(['company_id'=>$company,'warehouse_id'=>$warehouse,'item_id'=>$item,'quantity'=>0,'value'=>0]);return DB::table('ims_balances')->where('company_id',$company)->where('warehouse_id',$warehouse)->where('item_id',$item)->lockForUpdate()->first();}
 private static function move(int $company,int $document,object $b,string $q,string $value):void {$quantity=bcadd($b->quantity,$q,3);$total=bcadd($b->value,$value,2);DB::table('ims_balances')->where('id',$b->id)->update(['quantity'=>$quantity,'value'=>$total]);DB::table('ims_movements')->insert(['company_id'=>$company,'document_id'=>$document,'warehouse_id'=>$b->warehouse_id,'item_id'=>$b->item_id,'quantity'=>$q,'value'=>$value,'balance_quantity'=>$quantity,'balance_value'=>$total,'created_at'=>now()]);}
 private static function error(string $message):never {throw ValidationException::withMessages(['stock'=>$message]);}
}
