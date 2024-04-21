<?php

namespace Tests\Unit\Services\Charge\Manager;

use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\PackingMaterial;
use Tests\FeatureTestCase;
use App\Services\Charge\Manager\BulkVEOrderManager;

class BulkVEOrderManagerTest extends FeatureTestCase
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
        $mock = $this->getMockBuilder(BulkVEOrderManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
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
            ['charge_base' => 3.5,'discount' => 1,'deliveries_count' => 1,'boxes_count' => 1],
            ['charge_base' => 7,'discount' => 2,'deliveries_count' => 1,'boxes_count' => 1],
            ['charge_base' => 14,'discount' => 1,'deliveries_count' => 2,'boxes_count' => 2],
            ['charge_base' => 35,'discount' => 0.1,'deliveries_count' => 10,'boxes_count' => 10],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(BulkOutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(BulkOutboundOrderDeliveryBox::class)->makePartial();
            $manager = Mockery::mock(BulkVEOrderManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取包材费
     */
    public function testGetPackingCharge()
    {
        $testList = [
            ['charge_base' => 15,'discount' => 1,'deliveries_count' => 10,'boxes_count' => 10, 'tray_count' => 1,'packing_material_charge' => 0],
            ['charge_base' => 150,'discount' => 0.1,'deliveries_count' => 10,'boxes_count' => 10, 'tray_count' => 100,'packing_material_charge' => 0],
            ['charge_base' => 16,'discount' => 1,'deliveries_count' => 1,'boxes_count' => 1, 'tray_count' => 1,'packing_material_charge' => 1],
            ['charge_base' => 115,'discount' => 1,'deliveries_count' => 10,'boxes_count' => 10, 'tray_count' => 1,'packing_material_charge' => 1],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $delivery = Mockery::mock(BulkOutboundOrderDelivery::class)->makePartial();
            $box = Mockery::mock(BulkOutboundOrderDeliveryBox::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkVEOrderManager::class)->makePartial();
            $material->name = '自定义';
            $material->charge = $item['packing_material_charge'];
            $box->packingMaterial = $material;
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $delivery->boxes = array_fill(0, $item['boxes_count'], $box);
            $order->deliveries = array_fill(0, $item['deliveries_count'], $delivery);
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
}
