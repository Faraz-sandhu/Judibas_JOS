<?php
namespace App\Modules\Ims\Services;
use App\Services\{PlatformAccess,ProductCompanyAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class Access {
 public static function names():array {return collect(config('product-catalogue.groups'))->firstWhere('id','ecommerce')['companies']??[];}
 public static function companies(Request $r){abort_unless(PlatformAccess::product($r,'inventory'),403);return DB::table('communication_companies')->whereIn('name',self::names())->when(!PlatformAccess::administrator($r),fn($q)=>$q->whereIn('id',ProductCompanyAccess::ids($r->user()->id,'inventory')))->orderBy('name')->get(['id','name']);}
 public static function company(Request $r):int {$v=$r->validate(['company_id'=>'required|integer']);$id=(int)$v['company_id'];abort_unless(self::companies($r)->contains('id',$id),403);return $id;}
 public static function role(Request $r,int $company):string {return PlatformAccess::administrator($r)?'admin':(DB::table('ims_members')->where('company_id',$company)->where('user_id',$r->user()?->id)->value('role')??'viewer');}
 public static function write(Request $r,int $company,bool $master=false):void {abort_unless(in_array(self::role($r,$company),$master?['admin']:['admin','operator']),403,'Your IMS role does not permit this action.');}
}
