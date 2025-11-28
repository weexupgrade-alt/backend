<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Services\Business\Charge\Manager\TruckServiceManager;
use Mockery;
use Tests\old\FeatureTestCase;

class TruckServiceManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试单次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'chargeTableToChargeItems',
        ];
        $mock = $this->getMockBuilder(TruckServiceManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试卡车服务将存储的扣费表转换为扣费项目
     */
    public function testChargeTableToChargeItems()
    {
        $testList = [
            ['base' => 1, 'chinese_name' => '扣费名称1', 'final_price' => 1],
            ['base' => 2, 'chinese_name' => '扣费名称2', 'final_price' => 2],
            ['base' => 100, 'chinese_name' => '扣费名称3', 'final_price' => 100],
        ];
        $manager = Mockery::mock(TruckServiceManager::class)->makePartial();
        $manager->shouldReceive('getChargeTable')->andReturn($testList);
        $chargeItems = $manager->chargeTableToChargeItems();
        foreach ($chargeItems as $key => $charge) {
            $this->assertEquals($testList[$key]['base'], $charge->price(), "测试数据:" . json_encode($testList[$key]));
        }
    }
}
