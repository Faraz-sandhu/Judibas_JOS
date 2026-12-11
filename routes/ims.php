<?php
use Illuminate\Support\Facades\Route;
use App\Modules\Ims\Http\Controllers\WorkspaceController;
Route::get('/ims',[WorkspaceController::class,'page']);
Route::get('/ims/api/bootstrap',[WorkspaceController::class,'bootstrap']);
Route::get('/ims/api/data',[WorkspaceController::class,'data']);
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/master/{resource}/{id?}',[WorkspaceController::class,'master'])->whereNumber('id');
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/stock',[WorkspaceController::class,'stock'])->middleware('throttle:60,1');
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/orders',[WorkspaceController::class,'order'])->middleware('throttle:60,1');
Route::get('/ims/api/export',[WorkspaceController::class,'export']);
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/categories/{id?}',[\App\Modules\Ims\Http\Controllers\CategoryController::class,'save'])->whereNumber('id');
Route::get('/ims/api/invoices',[\App\Modules\Ims\Http\Controllers\InvoiceController::class,'data']);
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/invoices',[\App\Modules\Ims\Http\Controllers\InvoiceController::class,'save'])->middleware('throttle:60,1');

Route::get('/ims/api/realtime/config',[\App\Modules\Ims\Http\Controllers\RealtimeController::class,'config']);
Route::post('/ims/api/realtime/auth',[\App\Modules\Ims\Http\Controllers\RealtimeController::class,'auth'])->middleware('throttle:120,1');

Route::get('/ims/api/commerce',[\App\Modules\Ims\Http\Controllers\CommerceController::class,'data']);
foreach(['settings','defaults','courier','order'] as $action)Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/commerce/'.$action,[\App\Modules\Ims\Http\Controllers\CommerceController::class,$action])->middleware('throttle:60,1');
Route::middleware(\App\Modules\Ims\Http\Middleware\PublishInventoryChange::class)->post('/ims/api/commerce/orders/{id}',[\App\Modules\Ims\Http\Controllers\CommerceController::class,'action'])->whereNumber('id')->middleware('throttle:60,1');

Route::get('/accounting/api/ims-orders',[\App\Modules\Ims\Http\Controllers\CommerceController::class,'accountOrders']);

Route::get('/ims/api/receipts/{id}/bill-lines',[\App\Modules\Ims\Http\Controllers\InvoiceController::class,'receipt'])->whereNumber('id');
