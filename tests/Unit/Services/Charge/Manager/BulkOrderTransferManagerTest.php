<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkOutboundOrder;
use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\Business\Charge\Manager\BulkOrderTransferManager;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\FeatureTestCase;

class BulkOrderTransferManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }

    /**
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/BulkOutboundOrder.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getShippingCharge',
            'getHandleCharge',
            'getPackingCharge',
            'getChangeBarcodeCharge',
            'getCategoryCharge',
            'getPickUpSelfCharge',
            'getRemotePrice',
            'getOverLongPrice',
            'getOverWeightPrice',
            'getOverLargePrice',
            'getBusySeasonCharge',
        ];
        $mock = $this->getMockBuilder(BulkOrderTransferManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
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
            ['charge_base' => 3,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 0],
            ['charge_base' => 6,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 0],
            ['charge_base' => 8,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 1],
            ['charge_base' => 26,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 1],
            ['charge_base' => 8,'currency' => 'USD','discount' => 0.5,'deliveries_count' => 1,'boxes_count' => 2,'tray_count' => 2],
            ['charge_base' => 36,'currency' => 'CAD','discount' => 0.5,'deliveries_count' => 1,'boxes_count' => 2,'tray_count' => 3],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $manager = Mockery::mock(BulkOrderTransferManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $order->boxes = collect(array_fill(0, $item['boxes_count'], $box));
            $order->user = $this->user;
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            // @codingStandardsIgnoreLine
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取自提费
     */
    public function testGetPickUpSelfCharge()
    {
        $testList = [
            ['charge_base' => 2,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 0,'is_truck' => 0],
            ['charge_base' => 3,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'tray_count' => 0,'is_truck' => 0],
            ['charge_base' => 5,'currency' => 'USD','discount' => 0.5,'deliveries_count' => 1,'boxes_count' => 5,'tray_count' => 0,'is_truck' => 0],
            ['charge_base' => 7.5,'currency' => 'CAD','discount' => 0.5,'deliveries_count' => 1,'boxes_count' => 5,'tray_count' => 0,'is_truck' => 0],
            ['charge_base' => 20,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 100,'tray_count' => 1,'is_truck' => 1],
            ['charge_base' => 20,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 100,'tray_count' => 1,'is_truck' => 1],
            ['charge_base' => 160,'currency' => 'USD','discount' => 0.8,'deliveries_count' => 1,'boxes_count' => 100,'tray_count' => 10,'is_truck' => 1],
            ['charge_base' => 160,'currency' => 'CAD','discount' => 0.8,'deliveries_count' => 1,'boxes_count' => 100,'tray_count' => 10,'is_truck' => 1],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $manager = Mockery::mock(BulkOrderTransferManager::class)->makePartial();
            $order->shouldReceive('getPickupSelfChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->custom_channel = true;
            $order->shipping_channel_key = $item['is_truck'] ? OutboundOrder::TYPE_SHIPPING_CHANNEL_TRUCK : '';
            $order->boxes = collect(array_fill(0, $item['boxes_count'], $box));
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getPickUpSelfCharge();
            // @codingStandardsIgnoreLine
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取品类费
     */
    public function testGetCategoryCharge()
    {
        $testList = [
            ['charge_base' => 0,'currency' => 'USD','deliveries_count' => 1,'boxes_count' => 1,'items_count' => 2,'is_transport' => 0],
            ['charge_base' => 0,'currency' => 'CAD','deliveries_count' => 1,'boxes_count' => 1,'items_count' => 2,'is_transport' => 0],
            ['charge_base' => 3,'currency' => 'USD','deliveries_count' => 1,'boxes_count' => 1,'items_count' => 3,'is_transport' => 0],
            ['charge_base' => 4.5,'currency' => 'CAD','deliveries_count' => 1,'boxes_count' => 1,'items_count' => 3,'is_transport' => 0],
            ['charge_base' => 6,'currency' => 'USD','deliveries_count' => 1,'boxes_count' => 2,'items_count' => 3,'is_transport' => 0],
            ['charge_base' => 9,'currency' => 'CAD','deliveries_count' => 1,'boxes_count' => 2,'items_count' => 3,'is_transport' => 0],
            ['charge_base' => 0,'currency' => 'USD','deliveries_count' => 1,'boxes_count' => 2,'items_count' => 100,'is_transport' => 1],
            ['charge_base' => 0,'currency' => 'CAD','deliveries_count' => 1,'boxes_count' => 2,'items_count' => 100,'is_transport' => 1],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $box = Mockery::mock(OutboundOrderDeliveryBox::class)->makePartial();
            $boxItem = Mockery::mock(OutboundOrderDeliveryBoxItem::class)->makePartial();
            $manager = Mockery::mock(BulkOrderTransferManager::class)->makePartial();
            $box->items = collect(array_fill(0, $item['items_count'], $boxItem));
            $order->boxes = collect(array_fill(0, $item['boxes_count'], $box));
            $order->is_transport = boolval($item['is_transport']);
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getCategoryCharge();
            if ($item['is_transport']) {
                // @codingStandardsIgnoreLine
                $this->assertNull($charge, "测试数据:" . json_encode($item));
            } else {
                // @codingStandardsIgnoreLine
                $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
            }
        }
    }
}
