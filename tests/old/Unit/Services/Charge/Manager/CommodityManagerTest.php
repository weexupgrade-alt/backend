<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Services\Business\Charge\Manager\CommodityManager;
use App\User;
use Database\Seeders\TestingSeeder;
use Mockery;
use Tests\old\FeatureTestCase;

class CommodityManagerTest extends FeatureTestCase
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
     * 测试多次扣费调用的费用
     */
    public function testChargeItemsMutiple()
    {
        $methods = [
            'getChangeBarcodeCharge',
        ];
        $mock = $this->getMockBuilder(CommodityManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsMutiple();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试单次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = [
            'getDiscardCharge',
        ];
        $mock = $this->getMockBuilder(CommodityManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnceParallel();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试小转大费用
     */
    public function testGetChangeBarcodeCharge()
    {
        $testList = [
            // 单价 * transferCount * discount
            ['base' => 0.3, 'currency' => 'USD', 'discount' => null, 'transferCount' => 1, 'warehouseId' => 1 ],
            ['base' => 0.4, 'currency' => 'CAD', 'discount' => null, 'transferCount' => 1, 'warehouseId' => 2 ],
            ['base' => 3, 'currency' => 'USD', 'discount' => 1, 'transferCount' => 10, 'warehouseId' => 3 ],
            ['base' => 4, 'currency' => 'CAD', 'discount' => 1, 'transferCount' => 10, 'warehouseId' => 4 ],
            ['base' => 0, 'currency' => 'USD', 'discount' => 0, 'transferCount' => 100, 'warehouseId' => 5 ],
            ['base' => 20, 'currency' => 'CAD', 'discount' => 0.5, 'transferCount' => 100, 'warehouseId' => 6 ],
        ];
        foreach ($testList as $item) {
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $manager = Mockery::mock(CommodityManager::class)->makePartial();
            $commodity->shouldReceive('getChangeBarcodeDiscount')->withArgs([$item['warehouseId']])->andReturn($item['discount']);
            $commodity->currency = $item['currency'];
            $commodity->transferCount = $item['transferCount'];
            $manager->chargeable = $commodity;
            $manager->setMeta(['warehouse_id' => $item['warehouseId']]);
            $charge = $manager->getChangeBarcodeCharge();
            $this->assertEquals($item['base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }
}
