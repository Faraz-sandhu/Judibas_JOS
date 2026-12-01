<?php

namespace Tests\Unit;

use App\Modules\Accounting\Services\ChequeOutlook;
use PHPUnit\Framework\TestCase;

class AccountingChequeOutlookTest extends TestCase
{
    public function test_forecast_uses_only_future_outstanding_cheques_and_alerts_do_not_double_count(): void
    {
        $row = fn($date, $status, $direction, $amount) => ['status'=>$status, 'direction'=>$direction, 'amount_minor'=>$amount, 'record'=>['cheque_date'=>$date, 'cheque_number'=>'TEST']];
        $result = ChequeOutlook::build([
            1=>$row('2026-12-02','pending','received',250001),
            2=>$row('2026-12-02','deposited','issued',100000),
            3=>$row('2026-12-01','pending','received',70000),
            4=>$row('2026-11-30','pending','issued',60000),
            5=>$row('2026-12-03','bounced','received',90000),
            6=>$row('2026-12-04','cleared','received',80000),
            7=>$row('2026-12-05','cancelled','issued',50000),
            8=>$row('2027-01-01','pending','received',40000),
            9=>$row('2026-12-31','clearing','issued',30000),
        ], '2026-12-01');
        $this->assertCount(30,$result['days']);
        $this->assertSame('2026-12-31',$result['to']);
        $this->assertSame(['date'=>'2026-12-02','inflow'=>'2500.01','outflow'=>'1000.00'],$result['days'][0]);
        $this->assertSame('300.00',$result['days'][29]['outflow']);
        $this->assertSame('0.00',$result['days'][1]['inflow']);
        $this->assertSame(5,$result['alert_total']);
        $this->assertSame(['bounced'=>1,'overdue'=>1,'today'=>1,'upcoming'=>2],$result['alert_counts']);
        $this->assertSame(5,$result['alerts'][0]['id']);
    }

    public function test_pending_pdc_amounts_are_assigned_only_to_the_matching_bank_account(): void
    {
        $make=fn($bank,$direction,$status,$amount)=>['status'=>$status,'direction'=>$direction,'amount_minor'=>$amount,'record'=>['bank_account_id'=>$bank,'cheque_date'=>'2026-12-10']];
        $result=ChequeOutlook::build([1=>$make(10,'issued','pending',50000),2=>$make(10,'received','deposited',20000),3=>$make(20,'issued','clearing',30000),4=>$make(10,'received','cleared',90000),5=>$make(20,'issued','bounced',70000)],'2026-12-01');
        $this->assertSame(['issued'=>'500.00','received'=>'200.00'],$result['accounts']->{10});
        $this->assertSame(['issued'=>'300.00','received'=>'0.00'],$result['accounts']->{20});
    }

    public function test_priority_list_is_bounded_but_counts_cover_every_cheque(): void
    {
        $rows=[];
        for($i=1;$i<=40;$i++) $rows[$i]=['status'=>'pending','direction'=>'issued','amount_minor'=>100,'record'=>['cheque_date'=>'2026-11-30']];
        $result=ChequeOutlook::build($rows,'2026-12-01');
        $this->assertSame(40,$result['alert_total']);
        $this->assertSame(40,$result['alert_counts']['overdue']);
        $this->assertCount(12,$result['alerts']);
        $this->assertSame('0.00',$result['days'][0]['inflow']);
    }
}
