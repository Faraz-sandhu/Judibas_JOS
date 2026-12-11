<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
class AccountingCompanyResetTest extends TestCase {
 use DatabaseTransactions;
 public function test_head_company_and_missing_backup_are_protected():void {
  $this->artisan('accounting:reset-company',['company'=>'Judibas GOC','--apply'=>true,'--confirm'=>'Judibas GOC'])->assertExitCode(1);
  $this->artisan('accounting:reset-company',['company'=>'Cruxlo','--apply'=>true,'--confirm'=>'Cruxlo'])->assertExitCode(1);
 }
 public function test_reset_also_works_without_the_unreleased_ims_invoice_table():void {
  if(\Illuminate\Support\Facades\Schema::hasTable('ims_accounting_invoices'))DB::statement('ALTER TABLE ims_accounting_invoices RENAME TO ims_invoice_links_unreleased');
  $this->test_reset_rebuilds_default_chart_and_keeps_other_company_and_ims();
 }
 public function test_reset_rebuilds_default_chart_and_keeps_other_company_and_ims():void {
  $id=DB::table('communication_companies')->insertGetId(['name'=>'Reset automated test','created_at'=>now(),'updated_at'=>now()]);
  $hasStock=\Illuminate\Support\Facades\Schema::hasTable('ims_items');$stock=$hasStock?DB::table('ims_items')->count():null;$goc=DB::table('accounting_accounts')->where('company_id',5983)->get()->toJson();
  $fixture=tempnam(sys_get_temp_dir(),'reset-test');file_put_contents($fixture,'PGDMP'.str_repeat('0',1100));
  try {$this->artisan('accounting:reset-company',['company'=>'Reset automated test','--apply'=>true,'--confirm'=>'Reset automated test','--backup'=>$fixture])->assertExitCode(0);
   $this->assertGreaterThanOrEqual(16,DB::table('accounting_accounts')->where('company_id',$id)->count());
   $this->assertFalse(DB::table('accounting_books')->where('company_id',$id)->exists());
   $this->assertSame($stock,$hasStock?DB::table('ims_items')->count():null);$this->assertSame($goc,DB::table('accounting_accounts')->where('company_id',5983)->get()->toJson());
  }finally{unlink($fixture);}
 }
}
