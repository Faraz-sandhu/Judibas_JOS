<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
class AccountingJournalDateFilterTest extends TestCase {
 use DatabaseTransactions;
 use \Tests\Concerns\UploadsAccountingProofFixtures;
 private int $company;
 protected function setUp():void {parent::setUp();$this->withSession(['judibas_admin'=>true]);$this->company=DB::table('communication_companies')->insertGetId(['name'=>'Budget test','created_at'=>now(),'updated_at'=>now()]);$this->postJson('/accounting/api/initialize',['company_id'=>$this->company])->assertOk();$this->postJson('/accounting/api/books',['company_id'=>$this->company,'version'=>0,'currency'=>'PKR','start_date'=>'2025-01-01','approval_required'=>false])->assertOk();}
 public function test_journal_date_range_and_marks_preserve_pagination():void {
  $expense=DB::table('accounting_accounts')->where('company_id',$this->company)->where('is_group',false)->where('root_type','Expense')->value('id');
  $capital=DB::table('accounting_accounts')->where('company_id',$this->company)->where('account_type','Capital')->value('id');
  $sample=['company_id'=>$this->company,'request_key'=>(string)\Illuminate\Support\Str::uuid(),'posting_date'=>'2026-03-01','kind'=>'general','lines'=>[['account_id'=>$expense,'debit'=>'10.00','credit'=>'0.00'],['account_id'=>$capital,'debit'=>'0.00','credit'=>'10.00']]];
  $j=$this->postJson('/accounting/api/journals',$sample)->assertOk()->json('journal');
  $row=(array)DB::table('accounting_journals')->find($j['id']);unset($row['id']);
  for($i=0;$i<52;$i++){$row['request_key']=(string)\Illuminate\Support\Str::uuid();$row['number']='BUDGET-PAGING-'.$i;DB::table('accounting_journals')->insert($row);}
  $params=['company_id'=>$this->company,'from'=>'2026-03-01','to'=>'2026-03-01'];
  DB::table('accounting_voucher_marks')->insert(['company_id'=>$this->company,'journal_id'=>$j['id'],'marked'=>true,'created_at'=>now(),'updated_at'=>now()]);
  $this->getJson('/accounting/api/journals?'.http_build_query($params+['mark'=>'marked']))->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',$j['id']);
  $this->getJson('/accounting/api/journals?'.http_build_query($params+['mark'=>'unmarked']))->assertOk()->assertJsonPath('total',52);
  $this->getJson('/accounting/api/journals?'.http_build_query($params+['per_page'=>50]))->assertOk()->assertJsonCount(50,'data')->assertJsonPath('total',53);
  $this->getJson('/accounting/api/journals?'.http_build_query(array_replace($params,['from'=>'2026-04-01','to'=>'2026-04-30'])))->assertOk()->assertJsonPath('total',0);
  $this->getJson('/accounting/api/journals?'.http_build_query($params+['per_page'=>50,'page'=>2]))->assertOk()->assertJsonCount(3,'data')->assertJsonPath('total',53);
  $this->getJson('/accounting/api/journals?'.http_build_query(array_replace($params,['from'=>'2026-04-01'])))->assertStatus(422);
 }

}
