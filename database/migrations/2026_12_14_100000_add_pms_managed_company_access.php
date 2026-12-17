<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 public function up():void {
  DB::table('pms_permissions')->insertOrIgnore(['permission_key'=>'company-manage','permission_name'=>'Manage PMS Companies','created_at'=>now(),'updated_at'=>now()]);
  \Illuminate\Support\Facades\Cache::forget('pms.authorization.permission_definitions');
  Schema::table('pms_companies',fn(Blueprint $t)=>$t->boolean('managed_in_pms')->default(false));
  Schema::create('pms_company_members',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('pms_companies')->cascadeOnDelete();$t->foreignId('user_id')->constrained('users')->cascadeOnDelete();$t->timestamps();$t->unique(['company_id','user_id']);});
 }
 public function down():void {DB::table('pms_permission_roles')->whereIn('permission_id',DB::table('pms_permissions')->where('permission_key','company-manage')->select('id'))->delete();DB::table('pms_permissions')->where('permission_key','company-manage')->delete();Schema::dropIfExists('pms_company_members');Schema::table('pms_companies',fn(Blueprint $t)=>$t->dropColumn('managed_in_pms'));}
};
