<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
 public function up():void {
  Schema::create('ims_categories',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->foreignId('parent_id')->nullable()->constrained('ims_categories');$t->string('name',100);$t->string('path',500);$t->boolean('active')->default(true);$t->timestamps();$t->unique(['company_id','path']);});
  foreach(DB::table('ims_items')->whereNotNull('category_path')->get(['id','company_id','category_path']) as $item){$parent=null;$path='';foreach(array_filter(array_map('trim',explode('/',$item->category_path))) as $name){$path=$path?($path.' / '.$name):$name;$row=DB::table('ims_categories')->where('company_id',$item->company_id)->where('path',$path)->first();$parent=$row?->id??DB::table('ims_categories')->insertGetId(['company_id'=>$item->company_id,'parent_id'=>$parent,'name'=>$name,'path'=>$path,'active'=>true,'created_at'=>now(),'updated_at'=>now()]);}DB::table('ims_items')->where('id',$item->id)->update(['category_path'=>$path?:null]);}
 }
 public function down():void {Schema::dropIfExists('ims_categories');}
};
