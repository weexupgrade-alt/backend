<?php

namespace Tests\Unit\Services\Charge\Manager;

use Mockery;
use App\Helper;
use App\BulkWarehouseEntry;
use Tests\FeatureTestCase;
use App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingExpressManager;

class BulkThirdPartyUnloadingExpressManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/WarehouseEntry/ThirdPartyUnloadingExpress.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnce()
    {
        $methods = ['getUnloadingCharge','getUnloadingBoxes','getUnloadingSkus'];
        $mock = $this->getMockBuilder(UnloadingExpressManager::class)->disableOriginalConstructor()->setMethods($methods)->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsAtOnce();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试卸柜取柜费
     */
    public function testGetUnloadingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_UNLOADING') as $item) {
            $entry = Mockery::mock(BulkWarehouseEntry::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingExpressManager($entry);
            $chargeItem = $manager->getUnloadingCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试卸柜箱数附加费
     */
    public function testGetUnloadingBoxesCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_UNLOADING_BOXES') as $item) {
            $entry = Mockery::mock(BulkWarehouseEntry::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            // 没有扣费逻辑
            // $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingExpressManager($entry);
            $chargeItem = $manager->getUnloadingBoxes();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
        }
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试卸柜品类附加费
     */
    public function testGetUnloadingSkusCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_UNLOADING_SKUS') as $item) {
            $entry = Mockery::mock(BulkWarehouseEntry::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            // 没有扣费逻辑
            // $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturn($item['count']);
            $manager = new UnloadingExpressManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
        }
    }
}
