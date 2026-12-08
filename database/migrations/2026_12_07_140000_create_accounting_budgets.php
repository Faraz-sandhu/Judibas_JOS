<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('accounting_budgets',function(Blueprint $t){$t->id();$t->unsignedBigInteger('company_id');$t->date('from_date');$t->date('to_date');$t->unsignedInteger('version')->default(1);$t->json('estimates');$t->timestamps();$t->unique(['company_id','from_date','to_date']);});}
 public function down():void {Schema::dropIfExists('accounting_budgets');}
};
