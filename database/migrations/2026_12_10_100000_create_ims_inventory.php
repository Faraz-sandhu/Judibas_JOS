<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  foreach(['warehouses','parties','items'] as $kind)Schema::create('ims_'.$kind,function(Blueprint $t)use($kind){
   $t->id();$t->foreignId('company_id')->constrained('communication_companies')->restrictOnDelete();$t->string('name',150);$t->boolean('active')->default(true);
   if($kind==='items'){$t->string('sku',60);$t->string('unit',30)->default('pcs');$t->decimal('reorder_quantity',18,3)->default(0);$t->unique(['company_id','sku']);}
   if($kind==='parties'){$t->string('kind',20);$t->string('email')->nullable();}
   $t->timestamps();$t->index('company_id');
  });
  Schema::create('ims_balances',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('warehouse_id')->constrained('ims_warehouses');$t->foreignId('item_id')->constrained('ims_items');$t->decimal('quantity',18,3)->default(0);$t->decimal('value',20,2)->default(0);$t->unique(['company_id','warehouse_id','item_id']);});
  Schema::create('ims_orders',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('supplier_id')->constrained('ims_parties');$t->date('order_date');$t->string('status',20)->default('open');$t->text('notes')->nullable();$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->index(['company_id','order_date']);});
  Schema::create('ims_order_lines',function(Blueprint $t){$t->id();$t->foreignId('order_id')->constrained('ims_orders');$t->foreignId('item_id')->constrained('ims_items');$t->decimal('quantity',18,3);$t->decimal('received',18,3)->default(0);$t->decimal('unit_cost',18,6);$t->unique(['order_id','item_id']);});
  Schema::create('ims_documents',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->uuid('request_key');$t->string('kind',30);$t->date('posting_date');$t->foreignId('warehouse_id')->constrained('ims_warehouses');$t->foreignId('destination_id')->nullable()->constrained('ims_warehouses');$t->foreignId('order_id')->nullable()->constrained('ims_orders');$t->string('reference',150)->nullable();$t->text('reason');$t->unsignedBigInteger('created_by')->nullable();$t->timestamps();$t->unique(['company_id','request_key']);$t->index(['company_id','posting_date']);});
  Schema::create('ims_movements',function(Blueprint $t){$t->id();$t->foreignId('document_id')->constrained('ims_documents');$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('warehouse_id')->constrained('ims_warehouses');$t->foreignId('item_id')->constrained('ims_items');$t->decimal('quantity',18,3);$t->decimal('value',20,2);$t->decimal('balance_quantity',18,3);$t->decimal('balance_value',20,2);$t->timestamp('created_at');$t->index(['company_id','item_id']);});
  Schema::create('ims_members',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('user_id')->constrained('users');$t->string('role',20)->default('viewer');$t->unique(['company_id','user_id']);});
 }
 public function down():void {foreach(['members','movements','documents','order_lines','orders','balances','items','parties','warehouses'] as $kind)Schema::dropIfExists('ims_'.$kind);}
};
