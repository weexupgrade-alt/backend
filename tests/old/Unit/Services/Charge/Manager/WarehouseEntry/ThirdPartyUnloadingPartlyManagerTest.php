<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingPartlyManager;
use App\Services\Internal\Notify\Feishu;
use Mockery;
use Tests\old\FeatureTestCase;

class ThirdPartyUnloadingPartlyManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/WarehouseEntry/ThirdPartyUnloadingPartly.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试卸柜取柜费
     */
    public function testGetUnloadingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_UNLOADING') as $item) {
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingPartlyManager($entry);
            $chargeItem = $manager->getUnloadingCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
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
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingPartlyManager($entry);
            $chargeItem = $manager->getUnloadingBoxes();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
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
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturn($item['count']);
            $manager = new UnloadingPartlyManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试费用为零
     */
    public function testTotalPriceIsZero()
    {
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
        $entry = Mockery::mock(InboundOrder::class)->makePartial();
        $entry->currency = 'USD';
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->shouldReceive('boxes->count')->andReturn(1);
        // SKU 少于 3
        $mock = Mockery::mock();
        $box = Mockery::mock();
        $mock->shouldReceive('select->get->pluck->unique->count')->andReturn(2);
        $mock->shouldReceive('sum')->andReturn(2);
        $box->shouldReceive('items')->andReturn($mock);
        $entry->boxes = [$box];
        $manager = new UnloadingPartlyManager($entry);
        $isZeroPermitted = $manager->isZeroPermitted();
        // 非首次上架
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(0, $chargeItem->price());
        $this->assertEquals(true, $isZeroPermitted);
        $notifyResult = $manager->notifyForZeroOrNegativePrice(0);
        // 推送通知等级为 info
        $this->assertEquals(Feishu::LEVEL_INFO, $notifyResult['level']);
        // 负数时推送等级为 critical
        $notifyResult = $manager->notifyForZeroOrNegativePrice(-1);
        $this->assertEquals(Feishu::LEVEL_CRITICAL, $notifyResult['level']);
        // 加币，卡车类型，有卡板数 不允许为零
        $entry->state = InboundOrder::STATE_SHIPPING;
        $entry->currency = 'CAD';
        $entry->is_truck = true;
        $entry->arrived_truck_count = 1;
        $isZeroPermitted = $manager->isZeroPermitted();
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertNotEquals(0, $chargeItem->price());
        $this->assertEquals(false, $isZeroPermitted);

        // 美元，卡车类型，有卡板数 允许为零
        $entry->currency = 'USD';
        $entry->is_truck = true;
        $entry->arrived_truck_count = 1;
        $isZeroPermitted = $manager->isZeroPermitted();
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(true, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(0, $chargeItem->price());

        // 非卡车类型，允许为零
        $entry->currency = 'USD';
        $entry->is_truck = false;
        $entry->arrived_truck_count = 0;
        $isZeroPermitted = $manager->isZeroPermitted();
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(0, $chargeItem->price());
        $this->assertEquals(true, $isZeroPermitted);
    }
}
