<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingExpressManager;
use App\Services\Internal\Notify\Feishu;
use Mockery;
use Tests\old\FeatureTestCase;

class ThirdPartyUnloadingExpressManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/WarehouseEntry/ThirdPartyUnloadingExpress.csv';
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
            $manager = new UnloadingExpressManager($entry);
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
            // 没有扣费逻辑
            // $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingExpressManager($entry);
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
            // 没有扣费逻辑
            // $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturn($item['count']);
            $manager = new UnloadingExpressManager($entry);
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
        $entry->shouldReceive('boxes->count')->andReturn(1);
        // SKU 少于 3
        $mock = Mockery::mock();
        $box = Mockery::mock();
        $mock->shouldReceive('select->get->pluck->unique->count')->andReturn(2);
        $mock->shouldReceive('sum')->andReturn(2);
        $box->shouldReceive('items')->andReturn($mock);
        $entry->boxes = [$box];
        $manager = new UnloadingExpressManager($entry);
        $isZeroPermitted = $manager->isZeroPermitted();
        // 美元 允许为零
        $this->assertEquals(true, $isZeroPermitted);
        $notifyResult = $manager->notifyForZeroOrNegativePrice(0);
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(0, $chargeItem->price());
        // 推送通知等级为 info
        $this->assertEquals(Feishu::LEVEL_INFO, $notifyResult['level']);
        // 负数时推送等级为 critical
        $notifyResult = $manager->notifyForZeroOrNegativePrice(-1);
        $this->assertEquals(Feishu::LEVEL_CRITICAL, $notifyResult['level']);
        // 加币 不允许为零
        $entry->currency = 'CAD';
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertNotEquals(0, $chargeItem->price());
    }
}
