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
     * @test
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
     * @test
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
            $this->assertEquals($item['base'], $charge->price());
        }
    }
}
