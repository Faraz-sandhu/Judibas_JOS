<?php
namespace App\Modules\Pms\Services;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
class PmsVisibility {
 public static function unrestricted():bool {if(!request()->hasSession()||(!\Illuminate\Support\Facades\Auth::id()&&!request()->session()->get('judibas_admin')))return true;return \App\Services\PlatformAccess::administrator(request())||PmsAuth::user()?->hasRole('admin');}
 public static function allProjects():bool {return self::unrestricted()||PmsAccess::allows(request(),'project-view-all');}
 public static function companyIds():array {
  if(request()->attributes->has('pms.company_ids'))return request()->attributes->get('pms.company_ids');
  $query=DB::table('pms_companies')->where(fn($q)=>$q->whereNotNull('platform_company_id')->orWhere('managed_in_pms',true));
  $allowed=PmsCompanyContext::platformIds();
  if($allowed!==null)$query->where(fn($q)=>$q->whereIn('platform_company_id',$allowed)->orWhereIn('id',DB::table('pms_company_members')->where('user_id',PmsAuth::id())->select('company_id')));
  if($selected=PmsCompanyContext::selected())$query->where('platform_company_id',$selected->id);
  $ids=$query->pluck('id')->all();
  request()->attributes->set('pms.company_ids',$ids);return $ids;
 }
 public static function teamTasks():bool {return !self::allProjects()&&PmsAccess::allows(request(),'task-view-team');}
 public static function teamDepartmentIds():array {if(!self::teamTasks())return [];return DB::table('pms_user_departments')->where('user_id',PmsAuth::id())->pluck('dept_id')->all();}
 public static function assignedTaskIds(){return DB::table('pms_tasks')->where(function($t){$t->whereIn('id',DB::table('pms_task_user')->where('user_id',PmsAuth::id())->select('task_id'))->orWhereIn('id',DB::table('pms_subtasks')->join('pms_subtask_user','pms_subtask_user.subtask_id','=','pms_subtasks.id')->where('pms_subtask_user.user_id',PmsAuth::id())->select('pms_subtasks.task_id'));if(self::teamTasks())$t->orWhereIn('department_id',self::teamDepartmentIds());})->select('id');}
 public static function projects(Builder $q):void {
  if(PmsCompanyContext::restrict())$q->whereIn('pms_projects.company_id',self::companyIds());
  if(self::unrestricted())return;
  if(!self::allProjects())$q->whereHas('tasks');
 }
 public static function tasks(Builder $q):void {
  if(PmsCompanyContext::restrict())$q->where(function(Builder $t){$t->whereIn('pms_tasks.project_id',DB::table('pms_projects')->whereIn('company_id',self::companyIds())->select('id'));if(!PmsCompanyContext::selected()&&!PmsCompanyContext::catalogueAll())$t->orWhereNull('pms_tasks.project_id');});
  if(self::unrestricted())return;
  if(!self::allProjects())$q->whereIn('pms_tasks.id',self::assignedTaskIds());
 }
 public static function subtasks(Builder $q):void {
  if(PmsCompanyContext::restrict()){
   $parents=DB::table('pms_tasks')->where(function($t){$t->whereIn('project_id',DB::table('pms_projects')->whereIn('company_id',self::companyIds())->select('id'));if(!PmsCompanyContext::selected()&&!PmsCompanyContext::catalogueAll())$t->orWhereNull('project_id');})->select('id');
   $q->whereIn('pms_subtasks.task_id',$parents);
  }
  if(self::unrestricted())return;
  if(!self::allProjects())$q->where(fn($s)=>$s->whereIn('pms_subtasks.task_id',self::assignedTaskIds())->orWhereHas('users',fn($u)=>$u->where('users.id',PmsAuth::id())));
 }
 public static function sprints(Builder $q):void {
  if(PmsCompanyContext::restrict())$q->whereIn('pms_sprints.project_id',DB::table('pms_projects')->whereIn('company_id',self::companyIds())->select('id'));
  if(self::allProjects())return;
  if(self::teamTasks()){$q->whereHas('project')->where(fn($s)=>$s->whereIn('department_id',self::teamDepartmentIds())->orWhereHas('tasks'));return;}
  $q->whereHas('project')->whereExists(function($tasks){$tasks->selectRaw('1')->from('pms_tasks')->whereColumn('pms_tasks.project_id','pms_sprints.project_id')->whereRaw('(pms_tasks.department_id = pms_sprints.department_id OR (pms_tasks.department_id IS NULL AND pms_sprints.department_id IS NULL))')->where(fn($t)=>$t->whereIn('pms_tasks.id',DB::table('pms_task_user')->where('user_id',PmsAuth::id())->select('task_id'))->orWhereIn('pms_tasks.id',DB::table('pms_subtasks')->join('pms_subtask_user','pms_subtask_user.subtask_id','=','pms_subtasks.id')->where('pms_subtask_user.user_id',PmsAuth::id())->select('pms_subtasks.task_id')));});
 }
 public static function syncCompanies():void {
  $changed=false;
  foreach(DB::table('communication_companies')->whereNotIn('id',DB::table('pms_companies')->whereNotNull('platform_company_id')->select('platform_company_id'))->get() as $c){
   $legacy=DB::table('pms_companies')->whereNull('platform_company_id')->where('managed_in_pms',false)->whereRaw('LOWER(name) = ?',[mb_strtolower($c->name)])->first();
   if($legacy)DB::table('pms_companies')->where('id',$legacy->id)->update(['platform_company_id'=>$c->id,'name'=>$c->name,'updated_at'=>now()]);
   else DB::table('pms_companies')->insertOrIgnore(['name'=>self::sharedCompanyName($c),'platform_company_id'=>$c->id,'status'=>true,'created_at'=>now(),'updated_at'=>now()]);
   $changed=true;
  }
  foreach(DB::table('pms_companies')->join('communication_companies','communication_companies.id','=','pms_companies.platform_company_id')->whereColumn('pms_companies.name','<>','communication_companies.name')->get(['pms_companies.id','pms_companies.name as current_name','communication_companies.name','communication_companies.id as platform_id']) as $c){$name=self::sharedCompanyName((object)['id'=>$c->platform_id,'name'=>$c->name],$c->id);if($name!==$c->current_name){DB::table('pms_companies')->where('id',$c->id)->update(['name'=>$name,'updated_at'=>now()]);$changed=true;}}
  if($changed)request()->attributes->remove('pms.company_ids');
 }
 private static function sharedCompanyName(object $company,?int $except=null):string {
  $name=$company->name;$attempt=0;
  while(DB::table('pms_companies')->when($except,fn($q)=>$q->where('id','<>',$except))->whereRaw('LOWER(name) = ?',[mb_strtolower($name)])->exists()){
   $suffix=' (shared '.$company->id.($attempt?'-'.$attempt:'').')';$name=mb_substr($company->name,0,255-mb_strlen($suffix)).$suffix;$attempt++;
  }
  return $name;
 }
 public static function assignees(Builder $q,?int $companyId):void {$q->where('users.is_active',true)->where(fn($member)=>$member->whereIn('users.id',DB::table('user_product_access')->where('product_slug','projects')->select('user_id'))->orWhere('users.judibas_administrator',true));if(!$companyId)return;$platform=DB::table('pms_companies')->where('id',$companyId)->value('platform_company_id');if(!$platform){$q->where(fn($u)=>$u->where(fn($member)=>$member->whereIn('users.id',DB::table('pms_company_members')->where('company_id',$companyId)->select('user_id'))->whereIn('users.id',DB::table('user_product_access')->where('product_slug','projects')->select('user_id')))->orWhere('users.judibas_administrator',true)->orWhereHas('roles',fn($r)=>$r->where('role_key','admin')));return;}$q->where(fn(Builder $u)=>$u->where(function($scoped)use($platform){\App\Services\ProductCompanyAccess::users($scoped,'projects',[(int)$platform]);})->orWhereIn('users.id',DB::table('pms_company_members')->where('company_id',$companyId)->select('user_id'))->orWhere('users.judibas_administrator',true)->orWhereHas('roles',fn($r)=>$r->where('role_key','admin')));}
 public static function department(int $projectId,int $departmentId):void {abort_unless(DB::table('pms_department_project')->where('project_id',$projectId)->where('department_id',$departmentId)->exists(),422,'Select a department linked to this project.');}
}
