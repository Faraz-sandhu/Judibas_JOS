<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('accounting_journals',fn(Blueprint $t)=>$t->string('payment_method',30)->nullable()); }
 public function down(): void { Schema::table('accounting_journals',fn(Blueprint $t)=>$t->dropColumn('payment_method')); }
};
