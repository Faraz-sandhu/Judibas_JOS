<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::create('ims_receipt_bills',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('document_id')->unique()->constrained('ims_documents');$t->foreignId('invoice_id')->unique()->constrained('accounting_invoices')->restrictOnDelete();$t->timestamps();});}
 public function down():void{Schema::dropIfExists('ims_receipt_bills');}
};
