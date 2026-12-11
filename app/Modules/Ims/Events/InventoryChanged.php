<?php
namespace App\Modules\Ims\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
class InventoryChanged implements ShouldBroadcastNow {
 public function __construct(public int $companyId){}
 public function broadcastOn():array{return [new PrivateChannel('ims.company.'.$this->companyId)];}
 public function broadcastAs():string{return 'ims.changed';}
 public function broadcastWith():array{return ['company_id'=>$this->companyId];}
}
