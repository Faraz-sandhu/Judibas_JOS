<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class ImsTest extends TestCase {
 use DatabaseTransactions;
 private int $company;private int $item;private int $warehouse;private int $second;
 protected function setUp():void {parent::setUp();$this->withSession(['judibas_admin'=>true]);config(['product-catalogue.groups'=>[['id'=>'ecommerce','companies'=>['IMS automated test']]]]);$this->company=DB::table('communication_companies')->insertGetId(['name'=>'IMS automated test','created_at'=>now(),'updated_at'=>now()]);$this->item=$this->master('items',['name'=>'Laptop stand','sku'=>'STAND','unit'=>'pcs','reorder_quantity'=>2]);$this->warehouse=$this->master('warehouses',['name'=>'Main']);$this->second=$this->master('warehouses',['name'=>'Branch']);}
 private function master(string $type,array $v):int {return $this->postJson('/ims/api/master/'.$type,$v+['company_id'=>$this->company,'active'=>true])->assertOk()->json('id');}
 private function stock(string $kind,string $qty,string $cost='0'):array {return ['company_id'=>$this->company,'request_key'=>(string)Str::uuid(),'kind'=>$kind,'posting_date'=>date('Y-m-d'),'warehouse_id'=>$this->warehouse,'destination_id'=>$kind==='transfer'?$this->second:null,'reason'=>'Test movement','lines'=>[['item_id'=>$this->item,'quantity'=>$qty,'unit_cost'=>$cost]]];}
 public function test_realtime_config_and_channel_authorization_are_company_scoped():void {
  $this->getJson('/ims/api/realtime/config?company_id='.$this->company)->assertOk()->assertJsonPath('channel','ims.company.'.$this->company);
  $this->postJson('/ims/api/realtime/auth',['company_id'=>$this->company,'socket_id'=>'123.456','channel_name'=>'private-ims.company.999999'])->assertForbidden();
  $u=\App\Models\User::factory()->create(['is_active'=>true]);DB::table('user_product_access')->insert(['user_id'=>$u->id,'product_slug'=>'inventory','company_ids'=>json_encode([$this->company])]);$this->withSession(['judibas_admin'=>false])->actingAs($u);
  $this->getJson('/ims/api/realtime/config?company_id='.$this->company)->assertOk();
  $this->getJson('/ims/api/realtime/config?company_id=999999')->assertForbidden();
  $this->postJson('/ims/api/realtime/auth',['company_id'=>999999,'socket_id'=>'123.456','channel_name'=>'private-ims.company.999999'])->assertForbidden();
 }
 public function test_stock_cost_transfers_duplicate_requests_and_overselling():void {
  $open=$this->stock('opening','10','100');$this->postJson('/ims/api/stock',$open)->assertOk();$this->postJson('/ims/api/stock',$open)->assertOk();$this->assertSame(1,DB::table('ims_documents')->where('company_id',$this->company)->count());
  $this->postJson('/ims/api/stock',$this->stock('receipt','10','200'))->assertOk();
  $this->postJson('/ims/api/stock',$this->stock('issue','5'))->assertOk();
  $this->postJson('/ims/api/stock',$this->stock('transfer','5'))->assertOk();
  $b=DB::table('ims_balances')->where('company_id',$this->company)->where('warehouse_id',$this->warehouse)->first();$this->assertSame('10.000',$b->quantity);$this->assertSame('1500.00',$b->value);
  $this->assertEquals(2250,DB::table('ims_balances')->where('company_id',$this->company)->sum('value'));
  $overview=$this->getJson('/ims/api/data?company_id='.$this->company)->assertOk()->json('overview');$this->assertEquals(5,$overview['top_issued'][0]['quantity']);$this->assertEquals(2000,$overview['trend'][0]['incoming']);$this->assertEquals(750,$overview['trend'][0]['outgoing']);
  $count=DB::table('ims_documents')->count();$this->postJson('/ims/api/stock',$this->stock('issue','11'))->assertUnprocessable();$this->assertSame($count,DB::table('ims_documents')->count());
 }
 public function test_partial_order_receipts_reject_over_receiving():void {
  $supplier=$this->master('parties',['name'=>'Supplier','kind'=>'supplier']);$order=$this->postJson('/ims/api/orders',['company_id'=>$this->company,'supplier_id'=>$supplier,'order_date'=>date('Y-m-d'),'lines'=>[['item_id'=>$this->item,'quantity'=>'10','unit_cost'=>'15']]])->assertOk()->json('id');
  $v=$this->stock('receipt','6','999');$v['order_id']=$order;$this->postJson('/ims/api/stock',$v)->assertOk();$this->assertEquals(90,DB::table('ims_balances')->where('company_id',$this->company)->sum('value'));
  $v=$this->stock('receipt','5');$v['order_id']=$order;$this->postJson('/ims/api/stock',$v)->assertUnprocessable();
  $v=$this->stock('receipt','4');$v['order_id']=$order;$this->postJson('/ims/api/stock',$v)->assertOk();$this->assertSame('received',DB::table('ims_orders')->where('id',$order)->value('status'));
 }
 public function test_company_and_role_boundaries():void {
  $foreign=DB::table('communication_companies')->insertGetId(['name'=>'Other IMS','created_at'=>now(),'updated_at'=>now()]);$w=DB::table('ims_warehouses')->insertGetId(['company_id'=>$foreign,'name'=>'Other','active'=>true,'created_at'=>now(),'updated_at'=>now()]);$v=$this->stock('opening','2','10');$v['warehouse_id']=$w;$this->postJson('/ims/api/stock',$v)->assertUnprocessable();
  $u=\App\Models\User::factory()->create(['is_active'=>true]);DB::table('user_product_access')->insert(['user_id'=>$u->id,'product_slug'=>'inventory','company_ids'=>json_encode([$this->company])]);$this->withSession(['judibas_admin'=>false])->actingAs($u);
  $this->getJson('/ims/api/data?company_id='.$this->company)->assertOk();$this->getJson('/ims/api/data?company_id='.$foreign)->assertForbidden();$this->postJson('/ims/api/stock',$this->stock('opening','1','1'))->assertForbidden();
  $this->getJson('/ims/api/data?company_id='.$this->company)->assertJsonPath('accounting.can_access',false)->assertJsonPath('accounting.links',[]);
 }
 public function test_opening_duplicates_invalid_dates_and_unit_changes_are_blocked():void {
  $this->postJson('/ims/api/stock',$this->stock('opening','3','100'))->assertOk();
  $this->postJson('/ims/api/stock',$this->stock('opening','3','100'))->assertUnprocessable();
  $v=$this->stock('receipt','1','5');$v['posting_date']=date('Y-m-d',strtotime('-1 day'));$this->postJson('/ims/api/stock',$v)->assertUnprocessable();
  $v=$this->stock('receipt','1','5');$v['posting_date']=date('Y-m-d',strtotime('+1 day'));$this->postJson('/ims/api/stock',$v)->assertUnprocessable();
  $this->postJson('/ims/api/master/items/'.$this->item,['company_id'=>$this->company,'active'=>true,'name'=>'Stand','sku'=>'STAND','unit'=>'carton','reorder_quantity'=>2])->assertUnprocessable();
  $this->postJson('/ims/api/stock',$this->stock('issue','3'))->assertOk();$b=DB::table('ims_balances')->where('company_id',$this->company)->first();$this->assertSame('0.000',$b->quantity);$this->assertSame('0.00',$b->value);
 }
 public function test_assignment_uses_existing_product_company_access():void {
  $u=\App\Models\User::factory()->create(['is_active'=>true]);\App\Services\UserProductAccess::sync($u,['product_slugs'=>['inventory'],'company_ids'=>[$this->company],'product_company_ids'=>['inventory'=>[$this->company]],'ims_role'=>'operator']);
  $this->withSession(['judibas_admin'=>false])->actingAs($u);$this->postJson('/ims/api/stock',$this->stock('opening','1','10'))->assertOk();$this->postJson('/ims/api/master/warehouses',['company_id'=>$this->company,'name'=>'Forbidden','active'=>true])->assertForbidden();
 }
 public function test_catalogue_scope_also_restricts_super_admin():void {
  config(['product-catalogue.groups'=>[['id'=>'ecommerce','slug'=>'accounts','companies'=>['Bedizen','Judibas Store']]]]);
  $this->getJson('/ims/api/data?company_id='.$this->company)->assertForbidden();
  $id=DB::table('communication_companies')->where('name','Bedizen')->value('id')??DB::table('communication_companies')->insertGetId(['name'=>'Bedizen','created_at'=>now(),'updated_at'=>now()]);
  $this->getJson('/ims/api/data?company_id='.$id)->assertOk();
  $this->getJson('/ims/api/bootstrap')->assertOk()->assertJsonFragment(['name'=>'Bedizen'])->assertJsonMissing(['name'=>'IMS automated test']);
 }
 public function test_ims_has_its_own_card_and_does_not_grant_accounting_access():void {
  config(['product-catalogue.groups'=>[['id'=>'ecommerce','name'=>'E-commerce Accounting','slug'=>'accounts','description'=>'Accounts','planned'=>false,'companies'=>['IMS automated test']]]]);
  $r=\Illuminate\Http\Request::create('/products');$r->setLaravelSession(app('session')->driver());$r->session()->put('judibas_admin',true);
  $groups=\App\Services\ProductCatalogue::groups($r,[['slug'=>'accounts'],['slug'=>'inventory']]);$ims=collect($groups)->firstWhere('id','ims');
  $this->assertSame('/ims?company_id='.$this->company,$ims['companies'][0]['href']);$this->assertNull($ims['allHref']);$this->assertArrayNotHasKey('imsCompanies',collect($groups)->firstWhere('id','ecommerce'));
  $u=\App\Models\User::factory()->create(['is_active'=>true]);DB::table('user_product_access')->insert(['user_id'=>$u->id,'product_slug'=>'inventory','company_ids'=>json_encode([$this->company])]);$r->session()->put('judibas_admin',false);$r->setUserResolver(fn()=>$u);
  $groups=\App\Services\ProductCatalogue::groups($r,[['slug'=>'inventory']]);$this->assertSame(['ims'],array_column($groups,'id'));$this->assertCount(1,$groups[0]['companies']);
  $this->assertSame([],\App\Services\ProductCatalogue::groups($r,[['slug'=>'accounts']]));
 }
 public function test_category_hierarchy_renaming_and_company_validation():void {
  $root=$this->postJson('/ims/api/categories',['company_id'=>$this->company,'name'=>'Bedding','active'=>true])->assertOk()->json('id');
  $child=$this->postJson('/ims/api/categories',['company_id'=>$this->company,'name'=>'Sheets','parent_id'=>$root,'active'=>true])->assertOk()->json('id');
  $this->postJson('/ims/api/master/items/'.$this->item,['company_id'=>$this->company,'name'=>'Stand','sku'=>'STAND','unit'=>'pcs','active'=>true,'reorder_quantity'=>2,'category_path'=>'Bedding / Sheets'])->assertOk();
  $this->postJson('/ims/api/categories/'.$root,['company_id'=>$this->company,'name'=>'Home','active'=>true])->assertOk();
  $this->assertSame('Home / Sheets',DB::table('ims_items')->where('id',$this->item)->value('category_path'));
  $this->postJson('/ims/api/categories/'.$root,['company_id'=>$this->company,'name'=>'Loop','parent_id'=>$child,'active'=>true])->assertUnprocessable();
  $this->postJson('/ims/api/master/items/'.$this->item,['company_id'=>$this->company,'name'=>'Stand','sku'=>'STAND','unit'=>'pcs','active'=>true,'reorder_quantity'=>2,'category_path'=>'Unknown'])->assertUnprocessable();
 }
 public function test_ims_invoice_creates_one_real_accounting_draft_without_stock_or_ledger_changes():void {
  $this->postJson('/accounting/api/initialize',['company_id'=>$this->company])->assertOk();
  $this->postJson('/accounting/api/books',['company_id'=>$this->company,'version'=>0,'currency'=>'PKR','start_date'=>'2026-01-01','approval_required'=>false])->assertOk();
  $this->postJson('/accounting/api/parties',['company_id'=>$this->company,'kind'=>'customer','name'=>'IMS linked customer','active'=>true])->assertOk();
  $party=DB::table('accounting_parties')->where('company_id',$this->company)->value('id');
  $account=DB::table('accounting_accounts')->where('company_id',$this->company)->where('root_type','Income')->where('is_group',false)->value('id');
  $body=['company_id'=>$this->company,'kind'=>'sale','request_key'=>(string)Str::uuid(),'party_id'=>$party,'posting_date'=>'2026-12-11','due_date'=>'2026-12-20','lines'=>[['description'=>'Sample bedding','quantity'=>'2','rate'=>'1500','account_id'=>$account]]];
  $id=$this->postJson('/ims/api/invoices',$body)->assertOk()->assertJsonPath('invoice.status','draft')->json('invoice.id');
  $this->postJson('/ims/api/invoices',$body)->assertOk()->assertJsonPath('invoice.id',$id);
  $this->assertSame(1,DB::table('ims_accounting_invoices')->where('company_id',$this->company)->count());
  $this->assertSame(0,DB::table('accounting_journal_lines')->where('company_id',$this->company)->count());
  $this->assertSame(0,DB::table('ims_movements')->where('company_id',$this->company)->count());
  $this->getJson('/ims/api/invoices?company_id='.$this->company.'&kind=sale')->assertOk()->assertJsonPath('invoices.total',1);
  $body['lines'][0]['rate']='1700';$this->postJson('/ims/api/invoices',$body)->assertStatus(409);
 }
}
