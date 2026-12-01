<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Support\Facades\Blade;
class FinancialAmountDisplayTest extends TestCase {
 public function test_print_amounts_use_red_parentheses_only_for_negative_values():void{
  foreach(['-1,250.00','(1,250.00)'] as $value){$html=Blade::render('<x-financial-amount :formatted="$value"/>',['value'=>$value]);$this->assertStringContainsString('(1,250.00)',$html);$this->assertStringContainsString('color:#bc2f35',$html);}
  foreach(['1,250.00','0.00','-0.00'] as $value){$html=Blade::render('<x-financial-amount :formatted="$value"/>',['value'=>$value]);$this->assertStringNotContainsString('color:#bc2f35',$html);}
 }
}
