<?php
namespace App\Modules\Pms\Http\Controllers;
use App\Modules\Pms\Models\Company;
use App\Modules\Pms\Services\{PmsAccess,PmsVisibility};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class CompanyController {
 public function index(Request $r){
  PmsAccess::requirePermission($r,'company-manage');PmsVisibility::syncCompanies();
  $companies=Company::whereIn('id',PmsVisibility::companyIds())->withCount('projects')->orderBy('name')->get();
  $members=DB::table('pms_company_members')->whereIn('company_id',$companies->pluck('id'))->get()->groupBy('company_id');
  foreach($companies as $company)$company->setAttribute('member_ids',($members->get($company->id)??collect())->pluck('user_id')->values());
  $users=DB::table('users')->where('is_active',true)->where('status',1)->whereIn('id',DB::table('user_product_access')->where('product_slug','projects')->select('user_id'))->orderBy('name')->get(['id','name']);
  $users=$users->map(fn($u)=>(object)['id'=>$u->id,'name'=>$u->name,'eligible'=>true]);
  $retained=DB::table('users')->whereIn('id',$members->flatten(1)->pluck('user_id')->unique())->whereNotIn('id',$users->pluck('id'))->get(['id','name'])->map(fn($u)=>(object)['id'=>$u->id,'name'=>$u->name.' (inactive or no PMS access)','eligible'=>false]);
  return ['companies'=>$companies,'users'=>$users->concat($retained)->values()];
 }
 public function save(Request $r,?Company $company=null){
  PmsAccess::requirePermission($r,'company-manage');
  $r->merge(['name'=>preg_replace('/\s+/u',' ',trim((string)$r->input('name')))]);
  $retained=$company?DB::table('pms_company_members')->where('company_id',$company->id)->pluck('user_id')->all():[];
  $v=$r->validate(['name'=>['required','string','max:255',Rule::unique('pms_companies')->ignore($company?->id)],'email'=>'nullable|email|max:255','phone'=>'nullable|string|max:50','website'=>'nullable|url|max:2048','status'=>'required|boolean','member_ids'=>'present|array|max:1000','member_ids.*'=>['integer','distinct',Rule::exists('users','id')->where(fn($q)=>$q->where(fn($active)=>$active->where('is_active',true)->where('status',1)->whereIn('id',DB::table('user_product_access')->where('product_slug','projects')->select('user_id')))->orWhereIn('id',$retained))]]);
  abort_if($company?->platform_company_id&&$v['name']!==$company->name,422,'Rename shared companies in Judibas Administration.');
  return DB::transaction(function()use($company,$v){
   $members=$v['member_ids'];unset($v['member_ids']);
   if(!$company&&!\App\Services\PlatformAccess::administrator(request())&&($actor=\App\Modules\Pms\Services\PmsAuth::id()))$members=array_values(array_unique([...$members,$actor]));
   if($company)$company->update($v);else $company=Company::create($v+['managed_in_pms'=>true]);
   DB::table('pms_company_members')->where('company_id',$company->id)->whereNotIn('user_id',$members)->delete();
   foreach($members as $id)DB::table('pms_company_members')->insertOrIgnore(['company_id'=>$company->id,'user_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
   request()->attributes->remove('pms.company_ids');
   return response()->json(['message'=>'Company saved.','company'=>$company],$company->wasRecentlyCreated?201:200);
  });
 }
}
