<?php

namespace Tests\Unit\Services\Charge\Manager;

use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\Helper;
use Tests\FeatureTestCase;
use App\Services\Charge\Manager\BulkVCOrderManager;

class BulkVCOrderManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getHandleCharge',
            'getPackingCharge',
            'getChangeBarcodeCharge',
            'getCategoryCharge',
        ];
        $mock = $this->getMockBuilder(BulkVCOrderManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取处理费
     */
    public function testGetHandleCharge()
    {
        $testList = [
            ['charge_base' => 100,'discount' => 1,'deliveries_count' => 1,'tray_count' => 0],
            ['charge_base' => 10,'discount' => 0.1,'deliveries_count' => 1,'tray_count' => 0],
            ['charge_base' => 110,'discount' => 1,'deliveries_count' => 11,'tray_count' => 0],
            ['charge_base' => 105,'discount' => 1,'deliveries_count' => 1,'tray_count' => 1],
            ['charge_base' => 450,'discount' => 1.5,'deliveries_count' => 20,'tray_count' => 20],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(BulkOutboundOrderDelivery::class)->makePartial();
            $manager = Mockery::mock(BulkVCOrderManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->deliveries = collect(array_fill(0, $item['deliveries_count'], $delivery));
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
}
