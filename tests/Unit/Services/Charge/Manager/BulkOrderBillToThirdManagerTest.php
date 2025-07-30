<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkOutboundOrder;
use App\Helper;
use App\PackingMaterial;
use App\Services\Business\Charge\Manager\BulkOrderBillToThirdManager;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Carbon\Carbon;
use Tests\FeatureTestCase;

class BulkOrderBillToThirdManagerTest extends FeatureTestCase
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
            'getHandleCharge',
            'getPackingCharge',
        ];
        $mock = $this->getMockBuilder(BulkOrderBillToThirdManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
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
        // 9月1日之前沿用历史处理费
        Carbon::setTestNow('2025-08-31');
        $testList = [
            ['charge_base' => 0.8, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0],
            ['charge_base' => 1, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 450, 'material_weight' => 450, 'tray_count' => 0],
            ['charge_base' => 1.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 1.8, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1500, 'material_weight' => 1500, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 6.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1],
            ['charge_base' => 14, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1],
            ['charge_base' => 14, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1],
            ['charge_base' => 2, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 3000, 'material_weight' => 2000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 3000, 'material_weight' => 2000, 'tray_count' => 0],
            ['charge_base' => 2.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 5000, 'material_weight' => 5000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 5000, 'material_weight' => 5000, 'tray_count' => 0],
            ['charge_base' => 3, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 14000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 14000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 3.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 19000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 19000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 24000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 24000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 4.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 29000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 8, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 29000, 'material_weight' => 1000, 'tray_count' => 0],
            ['charge_base' => 3, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 0],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 0],
            ['charge_base' => 5.3, 'currency' => 'USD', 'discount' => 0.1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 10],
            ['charge_base' => 10.4, 'currency' => 'CAD', 'discount' => 0.1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 10],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOrderBillToThirdManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->shouldReceive('getWeightAttribute')->andReturn($item['box_weight']); // 获取重量
            $material->weight = $item['material_weight'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item)); // @codingStandardsIgnoreLine
        }

        Carbon::setTestNow('2025-09-01');
        $testList = [
            ['charge_base' => 1, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 1.3, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 2],
            ['charge_base' => 1.6, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 3],
            ['charge_base' => 1, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 450, 'material_weight' => 450, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 1.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 1.8, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1500, 'material_weight' => 1500, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 6.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1, 'items_count' => 1],
            ['charge_base' => 14, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1, 'items_count' => 1],
            ['charge_base' => 14, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 1000, 'material_weight' => 1000, 'tray_count' => 1, 'items_count' => 1],
            ['charge_base' => 2, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 3000, 'material_weight' => 2000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 3000, 'material_weight' => 2000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 2.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 5000, 'material_weight' => 5000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 5000, 'material_weight' => 5000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 3, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 14000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 14000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 3.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 19000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 19000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 24000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 24000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4.5, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 29000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 8, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 29000, 'material_weight' => 1000, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 3, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 5.3, 'currency' => 'USD', 'discount' => 0.1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 10, 'items_count' => 1],
            ['charge_base' => 10.4, 'currency' => 'CAD', 'discount' => 0.1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 10000, 'material_weight' => 10, 'tray_count' => 10, 'items_count' => 1],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOrderBillToThirdManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->shouldReceive('getWeightAttribute')->andReturn($item['box_weight']); // 获取重量
            $order->shouldReceive('countItems')->andReturn($item['items_count']); // 获取重量
            $material->weight = $item['material_weight'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item)); // @codingStandardsIgnoreLine
        }
        Carbon::setTestNow();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取打包费
     */
    public function testGetPackingCharge()
    {
        $testList = [
            ['charge_base' => 15,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 0,'tray_count' => 1],
            ['charge_base' => 20,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 0,'tray_count' => 1],
            ['charge_base' => 2.2,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.2,'tray_count' => 0],
            ['charge_base' => 2.3,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.3,'tray_count' => 0],
            ['charge_base' => 2.2,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.2,'tray_count' => 0],
            ['charge_base' => 2.3,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.3,'tray_count' => 0],
            ['charge_base' => 32.2,'currency' => 'USD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.2,'tray_count' => 2],
            ['charge_base' => 42.3,'currency' => 'CAD','discount' => 1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.3,'tray_count' => 2],
            ['charge_base' => 3.22,'currency' => 'USD','discount' => 0.1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.2,'tray_count' => 2],
            ['charge_base' => 4.23,'currency' => 'CAD','discount' => 0.1,'deliveries_count' => 1,'boxes_count' => 1,'material_charge' => 2.3,'tray_count' => 2],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(BulkOutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BulkOrderBillToThirdManager::class)->makePartial();
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $material->charge = $item['material_charge'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->meta = ['tray_count' => $item['tray_count']];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));// @codingStandardsIgnoreLine
        }
    }
}
