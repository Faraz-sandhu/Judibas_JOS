<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('ims_accounting_invoices',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->uuid('request_key');$t->foreignId('invoice_id')->constrained('accounting_invoices');$t->string('kind',20);$t->timestamps();$t->unique(['company_id','request_key']);$t->unique('invoice_id');});}
 public function down():void {Schema::dropIfExists('ims_accounting_invoices');}
};
