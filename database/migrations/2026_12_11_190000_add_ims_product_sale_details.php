<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration{
 public function up():void{Schema::table('ims_items',function(Blueprint $t){$t->decimal('sale_price',14,2)->default(0);$t->string('description',250)->nullable();});}
 public function down():void{Schema::table('ims_items',fn(Blueprint $t)=>$t->dropColumn(['sale_price','description']));}
};
