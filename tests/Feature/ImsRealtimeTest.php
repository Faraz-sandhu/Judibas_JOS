<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Modules\Ims\Events\InventoryChanged;
use App\Modules\Ims\Http\Middleware\PublishInventoryChange;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
class ImsRealtimeTest extends TestCase {
 public function test_changes_broadcast_after_commit_but_not_on_rollback_or_failure():void {
  Event::fake([InventoryChanged::class]);$m=new PublishInventoryChange;$r=Request::create('/ims/api/stock','POST',['company_id'=>123]);
  DB::beginTransaction();try{$m->handle($r,fn()=>response()->json(['ok'=>true]));Event::assertNotDispatched(InventoryChanged::class);}finally{DB::rollBack();}
  Event::assertNotDispatched(InventoryChanged::class);
  $m->handle($r,fn()=>response()->json(['message'=>'Invalid'],422));Event::assertNotDispatched(InventoryChanged::class);
  $m->handle($r,fn()=>response()->json(['ok'=>true]));Event::assertDispatched(InventoryChanged::class,fn($e)=>$e->companyId===123);Event::assertDispatchedTimes(InventoryChanged::class,1);
  $event=new InventoryChanged(123);$this->assertSame(['company_id'=>123],$event->broadcastWith());$this->assertSame('private-ims.company.123',$event->broadcastOn()[0]->name);
 }
}
