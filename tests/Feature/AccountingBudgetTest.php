<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AccountingBudgetTest extends TestCase {
 use DatabaseTransactions;
 use \Tests\Concerns\UploadsAccountingProofFixtures;
 private int $company;
 protected function setUp():void {parent::setUp();$this->withSession(['judibas_admin'=>true]);$this->company=DB::table('communication_companies')->insertGetId(['name'=>'Budget test','created_at'=>now(),'updated_at'=>now()]);$this->postJson('/accounting/api/initialize',['company_id'=>$this->company])->assertOk();$this->postJson('/accounting/api/books',['company_id'=>$this->company,'version'=>0,'currency'=>'PKR','start_date'=>'2025-01-01','approval_required'=>false])->assertOk();}
 public function test_budget_saves_only_estimates_and_rejects_stale_or_foreign_accounts():void {
  $expense=DB::table('accounting_accounts')->where('company_id',$this->company)->where('is_group',false)->where('root_type','Expense')->value('id');
  $scope=['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31'];$body=$scope+['version'=>0,'lines'=>[['account_id'=>$expense,'estimated'=>'100.00']]];
  $before=DB::table('accounting_journal_lines')->count();$this->postJson('/accounting/api/budget',$body)->assertOk();$result=$this->getJson('/accounting/api/budget?'.http_build_query($scope))->assertOk()->json();$this->assertSame('100.00',$result['summary']['estimated']);$this->assertSame('0.00',$result['summary']['actual']);$this->assertSame($before,DB::table('accounting_journal_lines')->count());
  $this->assertCount(DB::table('accounting_accounts')->where('company_id',$this->company)->count(),$result['rows']);
  $this->postJson('/accounting/api/budget',$body)->assertStatus(409);
  $this->postJson('/accounting/api/budget',$scope+['version'=>1,'lines'=>[['account_id'=>999999999,'estimated'=>'100.00']]])->assertStatus(422);
  $this->getJson('/accounting/api/budget?'.http_build_query(array_replace($scope,['to'=>'2025-01-01'])))->assertStatus(422);
 }
 public function test_actuals_are_scoped_by_company_dates_and_posting_status():void {
  $account=DB::table('accounting_accounts')->where('company_id',$this->company)->where('is_group',false)->where('root_type','Expense')->value('id');
  $capital=DB::table('accounting_accounts')->where('company_id',$this->company)->where('account_type','Capital')->value('id');
  foreach([['posted','2026-03-01','10.00'],['draft','2026-03-02','99.00'],['posted','2025-03-01','55.00']] as [$status,$date,$amount]){
   $body=['company_id'=>$this->company,'request_key'=>(string)\Illuminate\Support\Str::uuid(),'posting_date'=>$date,'kind'=>'general','lines'=>[['account_id'=>$account,'debit'=>$amount,'credit'=>'0.00'],['account_id'=>$capital,'debit'=>'0.00','credit'=>$amount]]];
   $j=$this->postJson('/accounting/api/journals',$body)->assertOk()->json('journal');
   if($status==='posted')$this->postJson('/accounting/api/journals/'.$j['id'].'/post',['company_id'=>$this->company,'version'=>$j['version']])->assertOk();
  }
  $this->getJson('/accounting/api/budget?'.http_build_query(['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31']))->assertOk()->assertJsonPath('summary.actual','10.00');
  $result=$this->getJson('/accounting/api/budget?'.http_build_query(['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31']))->json();$this->assertSame('10.00',collect($result['rows'])->firstWhere('id',$capital)['actual']);
  $this->postJson('/accounting/api/budget',['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31','version'=>0,'lines'=>[['account_id'=>$capital,'estimated'=>'150.00']]])->assertOk();
 }
 public function test_budget_permissions_block_unassigned_users():void {
  $user=\App\Models\User::factory()->create(['is_active'=>true]);
  \App\Services\UserProductAccess::sync($user,['product_slugs'=>['accounts'],'company_ids'=>[$this->company],'accounting_role'=>'viewer']);
  $this->withSession(['judibas_admin'=>false])->actingAs($user);
  $this->getJson('/accounting/api/budget?'.http_build_query(['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31']))->assertForbidden();
  $this->postJson('/accounting/api/budget',['company_id'=>$this->company,'from'=>'2026-01-01','to'=>'2026-12-31','version'=>0,'lines'=>[]])->assertForbidden();
 }

}
