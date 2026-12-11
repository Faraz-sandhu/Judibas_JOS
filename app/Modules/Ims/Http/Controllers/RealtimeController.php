<?php
namespace App\Modules\Ims\Http\Controllers;
use App\Modules\Ims\Services\Access;
use App\Services\PlatformSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
class RealtimeController {
 public function config(Request $r){$company=Access::company($r);return response()->json(PlatformSettings::clientConfig()+['channel'=>'ims.company.'.$company])->header('Cache-Control','private, no-store');}
 public function auth(Request $r){$company=Access::company($r);$r->validate(['socket_id'=>['required','string','regex:/^\d+\.\d+$/'],'channel_name'=>'required|string|max:150']);abort_unless($r->input('channel_name')==='private-ims.company.'.$company,403);abort_unless(in_array(config('broadcasting.default'),['reverb','pusher']),422);return Broadcast::connection()->validAuthenticationResponse($r,true);}
}
