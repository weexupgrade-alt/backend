<?php

namespace Tests\Unit\Services\Business\Charge\Manager;

use App\Helper;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\Business\Charge\Manager\BillToThirdManager;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\UnitTestCase;

class BillToThirdManagerTest extends UnitTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->user = User::find(80000);
    }

    /**
     * 获取TestData
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/BulkOutboundOrder.csv';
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
        $mock = $this->getMockBuilder(BillToThirdManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnceParallel();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取处理费
     */
    public function testGetHandleCharge()
    {
        // 2026年2月1日之前沿用历史处理费
        Carbon::setTestNow('2026-01-31');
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
            ['charge_base' => 1, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'item_count' => 2, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0],
            ['charge_base' => 1.2, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'item_count' => 3, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BillToThirdManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->shouldReceive('getWeightAttribute')->andReturn($item['box_weight']); // 获取重量
            if(isset($item['item_count'])) {
                $order->shouldReceive('countItems')->andReturn($item['item_count']); //产品数量
            }
            $material->weight = $item['material_weight'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item)); // @codingStandardsIgnoreLine
        }

        Carbon::setTestNow('2026-12-01');
        $testList = [
            ['charge_base' => 0.8, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 1],
            ['charge_base' => 1, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 2],
            ['charge_base' => 1.2, 'currency' => 'USD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 250, 'tray_count' => 0, 'items_count' => 3],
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
            ['charge_base' => 4, 'currency' => 'CAD', 'discount' => 1, 'deliveries_count' => 1, 'boxes_count' => 1, 'box_weight' => 250, 'material_weight' => 10, 'tray_count' => 0, 'items_count' => 11],
        ];
        foreach ($testList as $item) {
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BillToThirdManager::class)->makePartial();
            $order->shouldReceive('getProcessingChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $order->shouldReceive('getWeightAttribute')->andReturn($item['box_weight']); // 获取重量
            $order->shouldReceive('countItems')->andReturn($item['items_count']); // 产品数量
            $material->weight = $item['material_weight'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->currency = $item['currency'];
            $order->meta = ['tray_count' => $item['tray_count']];
            $manager->chargeable = $order;
            $charge = $manager->getHandleCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item)); // @codingStandardsIgnoreLine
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
            $order = Mockery::mock(OutboundOrder::class)->makePartial();
            $material = Mockery::mock(PackingMaterial::class)->makePartial();
            $manager = Mockery::mock(BillToThirdManager::class)->makePartial();
            $order->shouldReceive('getPackageChargeDiscount')->andReturn($item['discount']); // 获取折扣
            $material->charge = $item['material_charge'];
            $order->packingMaterial = $material;
            $order->user = $this->user;
            $order->meta = ['tray_count' => $item['tray_count']];
            $order->currency = $item['currency'];
            $manager->chargeable = $order;
            $charge = $manager->getPackingCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));// @codingStandardsIgnoreLine
        }
    }
}
