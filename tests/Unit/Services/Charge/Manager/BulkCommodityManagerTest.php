<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkCommodity;
use App\Services\Charge\Manager\BulkCommodityManager;
use Mockery;
use App\User;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;

class BulkCommodityManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试单次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = ['getDiscardCharge'];
        $mock = $this->getMockBuilder(BulkCommodityManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试多次扣费调用的费用
     */
    public function testChargeItemsMultiple()
    {
        $methods = ['getChangeBarcodeCharge'];
        $mock = $this->getMockBuilder(BulkCommodityManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsMutiple();
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试大转小费用
     */
    public function testGetChangeBarcodeCharge()
    {
        $testList = [
            // 单价 * transferCount * discount
            ['base' => 0.3, 'currency' => 'USD', 'discount' => null, 'transferCount' => 1, 'warehouseId' => 1 ],
            ['base' => 0.4, 'currency' => 'CAD', 'discount' => null, 'transferCount' => 1, 'warehouseId' => 2 ],
            ['base' => 3, 'currency' => 'USD', 'discount' => 1, 'transferCount' => 10, 'warehouseId' => 3 ],
            ['base' => 4, 'currency' => 'CAD', 'discount' => 1, 'transferCount' => 10, 'warehouseId' => 4 ],
            ['base' => 15, 'currency' => 'USD', 'discount' => 0.5, 'transferCount' => 100, 'warehouseId' => 5 ],
            ['base' => 0, 'currency' => 'CAD', 'discount' => 0, 'transferCount' => 100, 'warehouseId' => 6 ],
        ];
        foreach ($testList as $item) {
            $commodity = Mockery::mock(BulkCommodity::class)->makePartial();
            $manager = Mockery::mock(BulkCommodityManager::class)->makePartial();
            $commodity->shouldReceive('getChangeBarcodeDiscount')->withArgs([$item['warehouseId']])->andReturn($item['discount']);
            $commodity->currency = $item['currency'];
            $commodity->transferCount = $item['transferCount'];
            $manager->chargeable = $commodity;
            $manager->setMeta(['warehouse_id' => $item['warehouseId']]);
            $charge = $manager->getChangeBarcodeCharge();
            $this->assertEquals($item['base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试弃置费用
     */
    public function testGetDiscardCharge()
    {
        $testList = [
            // USD:(sizePrice + weightPrice) * transferCount
            // CAD:sizePrice * transferCount
            ['base' => 0.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 0.6, 'currency' => 'CAD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 0.6, 'currency' => 'USD', 'length' => 60, 'width' => 10, 'height' => 4,'weight' => 1,'hasBattery' => true,'transferCount' => 1],
            ['base' => 0.6, 'currency' => 'CAD', 'length' => 60, 'width' => 10, 'height' => 6,'weight' => 1,'hasBattery' => true,'transferCount' => 1],
            ['base' => 0.3, 'currency' => 'USD', 'length' => 60, 'width' => 10, 'height' => 5,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 1.2, 'currency' => 'CAD', 'length' => 60, 'width' => 10, 'height' => 7,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 0.3, 'currency' => 'USD', 'length' => 60, 'width' => 60, 'height' => 10,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 1.2, 'currency' => 'CAD', 'length' => 60, 'width' => 60, 'height' => 12,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 3.5, 'currency' => 'CAD', 'length' => 60, 'width' => 60, 'height' => 13,'weight' => 1,'hasBattery' => false,'transferCount' => 1],
            ['base' => 3, 'currency' => 'USD', 'length' => 60, 'width' => 60, 'height' => 10,'weight' => 1,'hasBattery' => false,'transferCount' => 10],
            ['base' => 12, 'currency' => 'CAD', 'length' => 60, 'width' => 60, 'height' => 12,'weight' => 1,'hasBattery' => false,'transferCount' => 10],
            ['base' => 0.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 6800,'hasBattery' => false,'transferCount' => 1],
            ['base' => 0.6, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 6800,'hasBattery' => true,'transferCount' => 1],
            ['base' => 0.2 + 0.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 13600,'hasBattery' => false,'transferCount' => 1],
            ['base' => 1.3, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 13600,'hasBattery' => true,'transferCount' => 1],
            ['base' => 0.6, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 22670,'hasBattery' => false,'transferCount' => 1],
            ['base' => 2.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 22670,'hasBattery' => true,'transferCount' => 1],
            ['base' => 1.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 31750,'hasBattery' => false,'transferCount' => 1],
            ['base' => 3.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 31750,'hasBattery' => true,'transferCount' => 1],
            ['base' => 5.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 31751,'hasBattery' => false,'transferCount' => 1],
            ['base' => 15.1, 'currency' => 'USD', 'length' => 1, 'width' => 1, 'height' => 1,'weight' => 31751,'hasBattery' => true,'transferCount' => 1],
            ['base' => 170, 'currency' => 'USD', 'length' => 60, 'width' => 60, 'height' => 11,'weight' => 31751,'hasBattery' => true,'transferCount' => 10],
        ];
        foreach ($testList as $item) {
            $commodity = Mockery::mock(BulkCommodity::class)->makePartial();
            $manager = Mockery::mock(BulkCommodityManager::class)->makePartial();
            $commodity->weight = $item['weight'];
            $commodity->height = $item['height'];
            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->currency = $item['currency'];
            $commodity->hasBattery = $item['hasBattery'];
            $commodity->transferCount = $item['transferCount'];
            $manager->chargeable = $commodity;
            $charge = $manager->getDiscardCharge();
            $this->assertEquals($item['base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
}
