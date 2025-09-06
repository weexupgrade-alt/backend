<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager;
use Mockery;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Tests\FeatureTestCase;

class OfficialUnloadingFullManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/WarehouseEntry/OfficialUnloadingFull.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试不同柜型的卸柜费用
     */
    public function testGetUnloadingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_UNLOADING') as $item) {
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试不同柜型的当场卸柜费用
     */
    public function testGetLiveUnloadingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_LIVE_UNLOADING') as $item) {
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->has_live_unloading_charge = true;
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getLiveUnloadingCharge();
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
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingBoxes();
            if ($item['charge_base'] == 0) {
                // 不计算该价格时，不返回 ChargeItem
                $this->assertNull($chargeItem, "TestData:" . json_encode($item));
            } else {
                // 实际计算时是单价 * 超出箱数，此处比较的 charge_base 是计算后的价格
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
            }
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
            Carbon::setTestNow($item['date']); // 设置当前时间
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->item_count = $item['items_count'];
            $entry->shouldReceive('items->select->get->pluck->unique->count')->times(1)->andReturn($item['count']);
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            if ($item['charge_base'] == 0) {
                // 不计算该价格时，不返回 ChargeItem
                $this->assertNull($chargeItem, "TestData:" . json_encode($item));
            } else {
                // 实际计算时是单价 * 超出品类（商品）数，此处比较的 charge_base 是计算后的价格
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
            }
        }
        Carbon::setTestNow();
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
        $entry->currency = 'CAD';
        $entry->user_id = 80000;
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->container_standard = '20GP';
        $entry->has_live_unloading_charge = false;
        $manager = new UnloadingFullManager($entry);
        $isZeroPermitted = $manager->isZeroPermitted();
        // 非首次上架
        $this->assertEquals(true, $isZeroPermitted);
        $notifyResult = $manager->notifyForZeroOrNegativePrice(0);
        // 推送通知等级为 info
        $this->assertEquals(Feishu::LEVEL_INFO, $notifyResult['level']);
        // 负数时推送等级为 critical
        $notifyResult = $manager->notifyForZeroOrNegativePrice(-1);
        $this->assertEquals(Feishu::LEVEL_CRITICAL, $notifyResult['level']);
        // 加币，有卸柜费
        $entry->state = InboundOrder::STATE_SHIPPING;
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertNotEquals(0, $chargeItem->price());
        // 美元，无卸柜费
        $entry->currency = 'USD';
        $manager = new UnloadingFullManager($entry);
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(true, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingCharge();
        $this->assertEquals(0, $chargeItem->price());
        // 美元，有当场卸柜费
        $entry->has_live_unloading_charge = true;
        $manager = new UnloadingFullManager($entry);
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getLiveUnloadingCharge();
        $this->assertNotEquals(0, $chargeItem->price());


        // 普通用户 箱子数 501 有卸柜箱子费
        $entry->has_live_unloading_charge = false;
        $entry->shouldReceive('boxes->count')->andReturnValues([501, 501,501, 501, 499]);
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingBoxes();
        $this->assertNotEquals(0, $chargeItem->price());

        // 特殊客户 箱子数 501 ，没有卸柜箱子费
        $entry->user_id = 82837;
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(true, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingBoxes();
        $this->assertEquals(0, $chargeItem->price());


        // 普通用户，箱子数 499，SKU数30，超过25，有卸柜SKU附加费
        $entry->user_id = 80000;
        $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturnValues([30, 30, 30, 30, 91, 91]);
        $entry->item_count = 1;
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingSkus();
        $this->assertNotEquals(0, $chargeItem->price());
        // 特殊客户，箱子数 499，SKU数低于90个，没有卸柜SKU附加费
        $entry->user_id = 82837;
        // $isZeroPermitted = $manager->isZeroPermitted();
        // $this->assertEquals(true, $isZeroPermitted);
        // $chargeItem = $manager->getUnloadingSkus();
        // $this->assertEquals(null, $chargeItem);
        // 超过 90个有费用
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
        $chargeItem = $manager->getUnloadingSkus();
        $this->assertNotEquals(0, $chargeItem->price());
    }
}
