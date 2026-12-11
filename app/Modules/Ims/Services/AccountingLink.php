<?php
namespace App\Modules\Ims\Services;
use App\Services\{PlatformAccess,ProductCompanyAccess,CompanyWorkspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class AccountingLink {
 public static function data(Request $r,int $company):array {
  $allowed=PlatformAccess::product($r,'accounts')&&(PlatformAccess::administrator($r)||in_array($company,ProductCompanyAccess::ids($r->user()->id,'accounts'),true));
  $book=DB::table('accounting_books')->where('company_id',$company)->first();
  $base=CompanyWorkspace::url('accounting',$company).'?workspace_group=ecommerce';
  return ['company_id'=>$company,'books_configured'=>(bool)$book,'currency'=>$book?->currency,'can_access'=>$allowed,'links'=>$allowed?['overview'=>$base.'#overview','sales'=>$base.'#sales','purchases'=>$base.'#purchases','customers'=>$base.'#customers','suppliers'=>$base.'#suppliers','chart'=>$base.'#chart','ledger'=>$base.'#ledger']:[], 'drafts_enabled'=>(bool)CommerceBridge::settings($company),'posting_enabled'=>false];
 }
}
