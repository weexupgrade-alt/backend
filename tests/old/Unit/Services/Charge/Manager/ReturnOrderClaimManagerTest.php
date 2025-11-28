<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\OutboundOrder;
use App\Services\Business\Charge\Manager\ReturnOrderClaimManager;
use Mockery;
use Tests\old\FeatureTestCase;

class ReturnOrderClaimManagerTest extends FeatureTestCase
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
        $methods = ['getHandleCharge'];
        $mock = $this->getMockBuilder(ReturnOrderClaimManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试处理费
     */
    public function testGetHandleCharge()
    {
        $testList = [
            // 单价 * transferCount
            ['base' => 0.5, 'currency' => 'USD', 'transferCount' => 1],
            ['base' => 5, 'currency' => 'USD', 'transferCount' => 10],
            ['base' => 0, 'currency' => 'CAD', 'transferCount' => 100],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $manager = Mockery::mock(ReturnOrderClaimManager::class)->makePartial();
            $order->currency = $item['currency'];
            $order->transferCount = $item['transferCount'];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
}
