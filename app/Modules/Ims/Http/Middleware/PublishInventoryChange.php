<?php
namespace App\Modules\Ims\Http\Middleware;
use App\Modules\Ims\Events\InventoryChanged;
use Illuminate\Support\Facades\DB;
class PublishInventoryChange {
 public function handle($request,\Closure $next){
  $response=$next($request);
  if($request->isMethod('POST')&&$response->getStatusCode()<300){
   $company=(int)$request->input('company_id');
   if($company>0)DB::afterCommit(function()use($company){try{event(new InventoryChanged($company));}catch(\Throwable $e){report($e);}});
  }
  return $response;
 }
}
