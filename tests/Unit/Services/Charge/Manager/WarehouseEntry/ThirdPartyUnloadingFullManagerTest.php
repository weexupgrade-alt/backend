<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager;
use Carbon\Carbon;
use Mockery;
use Tests\FeatureTestCase;

class ThirdPartyUnloadingFullManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/WarehouseEntry/ThirdPartyUnloadingFull.csv';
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
            $entry->entry_type = InboundOrder::TYPE_FULL;
            $entry->load_type = $item['load_type'];
            $entry->currency = $item['currency'];
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @test
     * @group Unit/Services/Charge/Manager
     * 测试卸柜当场卸柜费
     */
    public function testGetLiveUnloadingCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_LIVE_UNLOADING') as $item) {
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->has_live_unloading_charge = true;
            $entry->load_type = $item['load_type'];
            $entry->currency = $item['currency'];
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
            $entry->load_type = $item['load_type'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingBoxes();
            if ($item['charge_base'] == 0) {
                $this->assertNull($chargeItem, "TestData:" . json_encode($item));
            } else {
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
            $entry->load_type = $item['load_type'];
            $entry->currency = $item['currency'];
            $entry->item_count = $item['items_count'];
            $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturn($item['count']);
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            if ($item['charge_base'] == 0) {
                $this->assertNull($chargeItem, "TestData:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
            }
            Carbon::setTestNow();
        }
    }
}
