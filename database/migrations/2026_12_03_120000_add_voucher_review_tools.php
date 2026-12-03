<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void{
  Schema::create('accounting_voucher_marks',function(Blueprint $t){$t->id();$t->foreignId('company_id')->constrained('communication_companies');$t->unsignedBigInteger('journal_id');$t->boolean('marked')->default(false);$t->timestamps();$t->unique(['company_id','journal_id']);});
  if(DB::getDriverName()==='pgsql'){
   $sql=DB::selectOne("SELECT pg_get_functiondef('accounting_guard_journal()'::regprocedure) AS definition")->definition;
   $guard=" IF TG_OP='UPDATE' AND OLD.id::text=current_setting('judibas.edit_journal_id',true) AND OLD.status='posted' AND NEW.status='draft' AND OLD.reversal_of IS NULL AND (to_jsonb(NEW)-'status')=(to_jsonb(OLD)-'status') THEN RETURN NEW; END IF; ";
   DB::unprepared(preg_replace('/BEGIN/','BEGIN /* same_voucher_edit */'.$guard,$sql,1));
  }
 }
 public function down():void{
  if(DB::getDriverName()==='pgsql'){
   $sql=DB::selectOne("SELECT pg_get_functiondef('accounting_guard_journal()'::regprocedure) AS definition")->definition;
   $start=strpos($sql,' /* same_voucher_edit */');
   if($start!==false){$end=strpos($sql,'END IF;',$start)+strlen('END IF;');$sql=substr($sql,0,$start).substr($sql,$end);DB::unprepared($sql);}
  }
  Schema::dropIfExists('accounting_voucher_marks');
 }
};
