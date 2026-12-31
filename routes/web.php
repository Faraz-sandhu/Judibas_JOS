<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\CommunicationActionsController;
use App\Http\Controllers\CommunicationCallController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\CommunicationManagementController;
use App\Http\Controllers\CommunicationStoryController;
use App\Http\Controllers\CommunicationUsersController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\PortalController;
use App\Services\CommunicationAccess;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::get('/', [PortalController::class, 'index']);
Route::get('/products', [PortalController::class, 'index']);
Route::get('/judibas-it-services', function (Request $request) {
    if ($request->query->has('company_id') || $request->query->has('workspace_group')) {
        return redirect('/judibas-it-services');
    }
    return app(\App\Http\Controllers\CompanyWorkspaceController::class)
        ->show($request, 'accounting', 'judibas-it-services');
});
Route::get('/products/{slug}', [PortalController::class, 'index']);
Route::get('/careers', [\App\Http\Controllers\CvBankController::class, 'careers']);
Route::post('/careers/apply', [\App\Http\Controllers\CvBankController::class, 'apply'])->middleware('throttle:10,1');
Route::get('/careers/{companySlug}/jobs/{id}', [\App\Http\Controllers\CvBankController::class, 'jobDetails'])->whereNumber('id');
Route::get('/careers/{companySlug}', [\App\Http\Controllers\CvBankController::class, 'careers']);
Route::post('/careers/{companySlug}/apply', [\App\Http\Controllers\CvBankController::class, 'apply'])->middleware('throttle:10,1');
Route::post('/cv-bank/company-pages', [\App\Http\Controllers\CvBankController::class, 'saveCompanyPage']);
Route::get('/cv-bank/applications/{id}/cv', [\App\Http\Controllers\CvBankController::class, 'download'])->whereNumber('id');
Route::get('/cv-bank/applications/{id}/preview', [\App\Http\Controllers\CvBankController::class, 'preview'])->whereNumber('id');
Route::get('/cv-bank', [\App\Http\Controllers\CvBankController::class, 'dashboard']);
Route::get('/cv-bank/data', [\App\Http\Controllers\CvBankController::class, 'data']);
Route::post('/cv-bank/settings', [\App\Http\Controllers\CvBankController::class, 'saveSettings']);
Route::post('/cv-bank/jobs/{id}/restore', [\App\Http\Controllers\CvBankController::class, 'restoreJob'])->whereNumber('id');
Route::post('/cv-bank/departments', [\App\Http\Controllers\CvBankController::class, 'saveDepartment']);
Route::post('/cv-bank/jobs', [\App\Http\Controllers\CvBankController::class, 'saveJob']);
Route::delete('/cv-bank/jobs/{id}', [\App\Http\Controllers\CvBankController::class, 'deleteJob'])->whereNumber('id');
Route::patch('/cv-bank/applications/{id}', [\App\Http\Controllers\CvBankController::class, 'updateApplication'])->whereNumber('id');
Route::get('/branding/{file}', [PortalController::class, 'logo']);
Route::get('/blog/{article}', [PortalController::class, 'article']);
Route::get('/login', [PortalController::class, 'index']);
Route::post('/login', [EmployeeController::class, 'login'])->middleware('throttle:portal-login');
Route::post('/logout', [EmployeeController::class, 'logout']);
Route::get('/workspace/{slug}', [EmployeeController::class, 'workspace']);
Route::get('/admin', [PortalController::class, 'index']);
Route::post('/admin/login', [PortalController::class, 'login'])->middleware('throttle:portal-login');
Route::post('/admin/settings', [PortalController::class, 'save']);
Route::post('/admin/logout', [PortalController::class, 'logout']);
Route::get('/admin/api', [AdminController::class, 'data']);
Route::post('/admin/api/platform-settings/products', [\App\Http\Controllers\PlatformSettingsController::class, 'products']);
Route::get('/admin/api/platform-settings', [\App\Http\Controllers\PlatformSettingsController::class, 'index']);
Route::get('/admin/api/platform-settings/backups', [\App\Http\Controllers\BackupSettingsController::class, 'show']);
Route::post('/admin/api/platform-settings/backups', [\App\Http\Controllers\BackupSettingsController::class, 'save']);
Route::post('/admin/api/platform-settings/backups/run', [\App\Http\Controllers\BackupSettingsController::class, 'run']);
Route::post('/admin/api/platform-settings/mail', [\App\Modules\Pms\Http\Controllers\MailSettingController::class, 'update']);
Route::post('/admin/api/platform-settings/mail/test', [\App\Modules\Pms\Http\Controllers\MailSettingController::class, 'test']);
Route::post('/admin/api/platform-settings/realtime', [\App\Modules\Pms\Http\Controllers\RealtimeSettingController::class, 'update']);
Route::post('/admin/api/platform-settings/realtime/test', [\App\Modules\Pms\Http\Controllers\RealtimeSettingController::class, 'test']);
Route::get('/communication/api/realtime/config', function (Request $r) { CommunicationAccess::authorize($r); return response()->json(\App\Services\PlatformSettings::clientConfig())->header('Cache-Control','private, no-store'); });
Route::get('/admin/api/invitations', [\App\Http\Controllers\PlatformInvitationController::class,'index']);
Route::post('/admin/api/invitations', [\App\Http\Controllers\PlatformInvitationController::class,'store'])->middleware('throttle:communication-invite');
Route::post('/admin/api/invitations/{id}/update', [\App\Http\Controllers\PlatformInvitationController::class,'update'])->middleware('throttle:communication-invite')->whereNumber('id');
Route::post('/admin/api/invitations/{id}/link', [\App\Http\Controllers\PlatformInvitationController::class,'regenerateLink'])->middleware('throttle:communication-invite')->whereNumber('id');
Route::post('/admin/api/invitations/{id}/revoke', [\App\Http\Controllers\PlatformInvitationController::class,'revoke'])->whereNumber('id');
Route::get('/invitations/{token}', [\App\Http\Controllers\PlatformInvitationController::class,'page']);
Route::get('/invitations/{token}/details', [\App\Http\Controllers\PlatformInvitationController::class,'details']);
Route::post('/invitations/{token}', [\App\Http\Controllers\PlatformInvitationController::class,'accept'])->middleware('throttle:invitation-accept');
Route::post('/admin/api/{resource}/{id?}', [AdminController::class, 'save'])->whereNumber('id');
Route::delete('/admin/api/{resource}/{id}', [AdminController::class, 'delete'])->whereNumber('id');
foreach (array_keys(config('pages')) as $page) {
    Route::get('/'.$page, [PortalController::class, 'index']);
}

Route::get('/communication', [CommunicationController::class, 'page']);
Route::get('/communication/api', [CommunicationController::class, 'data']);
Route::post('/communication/api/review', [CommunicationController::class, 'review']);
Route::get('/communication/api/audits', [CommunicationController::class, 'audits']);
Route::get('/communication/api/conversations/{id}/shared', [CommunicationController::class, 'shared'])->whereNumber('id');
Route::post('/communication/api/conversations', [CommunicationController::class, 'createConversation']);
Route::get('/communication/api/conversations/{id}/messages', [CommunicationController::class, 'messages'])->whereNumber('id');
Route::post('/communication/api/conversations/{id}/messages', [CommunicationController::class, 'send'])->whereNumber('id')->middleware('throttle:communication-message');
Route::patch('/communication/api/messages/{id}', [CommunicationController::class, 'updateMessage'])->whereNumber('id');
Route::delete('/communication/api/messages/{id}', [CommunicationController::class, 'deleteMessage'])->whereNumber('id');
Route::get('/communication/api/attachments/{id}', [CommunicationController::class, 'attachment'])->whereNumber('id');
Route::get('/communication/api/stories', [CommunicationStoryController::class, 'index']);
Route::post('/communication/api/stories', [CommunicationStoryController::class, 'store']);
Route::delete('/communication/api/stories/{id}', [CommunicationStoryController::class, 'destroy'])->whereNumber('id');

Route::get('/communication/api/management', [CommunicationManagementController::class, 'data']);
Route::post('/communication/api/companies/{id?}', [CommunicationManagementController::class, 'company'])->whereNumber('id');
Route::post('/communication/api/groups/{id}', [CommunicationManagementController::class, 'group'])->whereNumber('id');
Route::delete('/communication/api/groups/{id}', [CommunicationManagementController::class, 'deleteGroup'])->whereNumber('id');
Route::post('/communication/api/announcements', [CommunicationManagementController::class, 'announce']);
Route::post('/communication/api/invitations', [CommunicationManagementController::class, 'invite'])->middleware('throttle:communication-invite');
Route::post('/communication/api/invitations/{id}/revoke', [CommunicationManagementController::class, 'revoke'])->whereNumber('id');
Route::get('/communication/invitations/{token}', [CommunicationManagementController::class, 'invitationPage']);
Route::post('/communication/invitations/{token}', [CommunicationManagementController::class, 'accept'])->middleware('throttle:invitation-accept');
Route::post('/communication/api/messages/{id}/reactions', [CommunicationController::class, 'react'])->whereNumber('id');
Route::post('/communication/api/profile', [CommunicationActionsController::class, 'profile']);
Route::get('/communication/api/avatars/{id}', [CommunicationActionsController::class, 'avatar'])->whereNumber('id');
Route::post('/communication/api/messages/{id}/pin', [CommunicationActionsController::class, 'pin'])->whereNumber('id');
Route::post('/communication/api/messages/{id}/forward', [CommunicationActionsController::class, 'forward'])->whereNumber('id')->middleware('throttle:communication-message');

Route::get('/communication/api/stories/{id}/attachment', [CommunicationStoryController::class, 'attachment'])->whereNumber('id');

Route::post('/communication/api/stories/{id}/view', [CommunicationStoryController::class, 'viewed'])->whereNumber('id');
Route::get('/communication/api/stories/{id}/viewers', [CommunicationStoryController::class, 'viewers'])->whereNumber('id');

Route::get('/communication/api/users', [CommunicationUsersController::class, 'data']);
Route::post('/communication/api/users/{id?}', [CommunicationUsersController::class, 'save'])->whereNumber('id');
Route::delete('/communication/api/users/{id}', [CommunicationUsersController::class, 'remove'])->whereNumber('id');

Route::post('/broadcasting/auth', function (Request $r) {
    CommunicationAccess::authorize($r);
    abort_unless(in_array(config('broadcasting.default'), ['reverb','pusher']),422,'Realtime is disabled.');
    $r->validate(['socket_id' => 'required|string|max:100', 'channel_name' => 'required|string|max:200']);
    if (CommunicationAccess::super($r)) {
        $r->setUserResolver(fn () => new GenericUser(['id' => 'super']));
    }

    return Broadcast::connection()->auth($r);
});

Route::prefix('/communication/api/calls')->group(function () {
    Route::post('/read', [CommunicationCallController::class, 'read']);
    $controller = CommunicationCallController::class;
    Route::get('/', [$controller, 'index']);
    Route::get('/state', [$controller, 'state']);
    Route::get('/ice', [$controller, 'ice'])->middleware('throttle:30,1,communication-call-ice:');
    Route::post('/', [$controller, 'store'])->middleware('throttle:10,1,communication-call-start:');
    Route::post('/{id}/signal', [$controller, 'signal'])->whereUuid('id')->middleware('throttle:240,1,communication-call-signal:');
    Route::post('/{id}/finish', [$controller, 'finish'])->whereUuid('id');
});

Route::get('/communication/api/presence', [\App\Http\Controllers\CommunicationPresenceController::class, 'index']);
Route::post('/communication/api/presence', [\App\Http\Controllers\CommunicationPresenceController::class, 'update'])->middleware('throttle:30,1,communication-presence:');

Route::post('/broadcasting/auth/batch', function (Request $r) {
 CommunicationAccess::authorize($r);
    abort_unless(in_array(config('broadcasting.default'), ['reverb','pusher']),422,'Realtime is disabled.');
 $v=$r->validate(['socket_id'=>'required|string|max:100','channels'=>'required|array|min:1|max:100','channels.*'=>'required|string|max:200|distinct']);
 if(CommunicationAccess::super($r))$r->setUserResolver(fn()=>new GenericUser(['id'=>'super']));
 $results=[];
 foreach($v['channels'] as $name){
  $r->merge(['channel_name'=>$name]);
  try{$results[$name]=['data'=>Broadcast::connection()->auth($r)];}
  catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e){$results[$name]=['error'=>'Channel authorization denied'];}
 }
 return response()->json(['channels'=>$results])->header('Cache-Control','private, no-store');
});

require __DIR__.'/pms.php';

require __DIR__.'/canteen.php';

require __DIR__.'/daymark.php';
require __DIR__.'/focus.php';

require __DIR__.'/accounting.php';

// Encrypted chat has separate storage and participant-only endpoints.
Route::prefix('communication/api/encrypted')->group(function () {
 $controller=\App\Http\Controllers\CommunicationEncryptedController::class;
 Route::get('/',[$controller,'index']);
 Route::post('/devices',[$controller,'register'])->middleware('throttle:15,1');
 Route::post('/threads',[$controller,'create'])->middleware('throttle:15,1');
 Route::get('/threads/{id}/messages',[$controller,'messages'])->whereUuid('id');
 Route::post('/threads/{id}/messages',[$controller,'send'])->whereUuid('id')->middleware('throttle:60,1');
 Route::post('/threads/{id}/signals',[$controller,'sendSignal'])->whereUuid('id')->middleware('throttle:60,1');
 Route::get('/threads/{id}/signals/{signal}',[$controller,'getSignal'])->whereUuid('id')->whereUuid('signal');
});

// Register after concrete API, receipt and invitation routes.
Route::get('/{workspace}/{companySlug}', [\App\Http\Controllers\CompanyWorkspaceController::class,'show'])
    ->where('workspace','pms|accounting|canteen|cv-bank|daymark')->where('companySlug','[a-z0-9]+(?:-[a-z0-9]+)*');

Route::get('/communication/api/conversations/{id}/protection', [\App\Http\Controllers\CommunicationProtectionController::class, 'show'])->whereNumber('id');
Route::put('/communication/api/conversations/{id}/protection', [\App\Http\Controllers\CommunicationProtectionController::class, 'save'])->whereNumber('id');

Route::post('/communication/api/protection-devices', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'register'])->middleware('throttle:20,1');
Route::get('/communication/api/conversations/{id}/key-access', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'show'])->whereNumber('id');
Route::post('/communication/api/conversations/{id}/key-request', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'requestAccess'])->whereNumber('id')->middleware('throttle:5,1');
Route::post('/communication/api/conversations/{id}/key-delivery', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'deliver'])->whereNumber('id')->middleware('throttle:20,1');
Route::post('/communication/api/conversations/{id}/key-acknowledge', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'acknowledge'])->whereNumber('id');
Route::post('/communication/api/conversations/{id}/key-recovery', [\App\Http\Controllers\CommunicationKeyAccessController::class, 'recovery'])->whereNumber('id');

Route::post('/communication/api/conversations/{id}/protection/rotate', [\App\Http\Controllers\CommunicationProtectionController::class, 'rotate'])->whereNumber('id')->middleware('throttle:5,1');
Route::get('/communication/api/conversations/{id}/protection/history/{key}', [\App\Http\Controllers\CommunicationProtectionController::class, 'history'])->whereNumber('id')->whereUuid('key');


require __DIR__.'/ims.php';
