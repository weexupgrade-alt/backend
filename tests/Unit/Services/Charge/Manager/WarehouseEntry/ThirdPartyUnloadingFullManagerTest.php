<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager;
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
     * 测试一次扣费调用的费用
     */
    public function testChargeItemsAtOnceUserPanel()
    {
        $returnData = [
            ['name' => 'UNLOADING','base' => 100,'discount' => null,'meta' => []],
            ['name' => 'LIVE_UNLOADING','base' => 0,'discount' => null,'meta' => []],
            ['name' => 'UNLOADING_BOXES','base' => 0,'discount' => null,'meta' => []],
            ['name' => 'UNLOADING_SKUS','base' => 0,'discount' => null,'meta' => []],
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['return' => $returnData] ]);
        $entry = factory(InboundOrder::class)->create();
        $manager = new UnloadingFullManager($entry);
        $priceTable = $manager->chargeItemsAtOnceUserPanel();
        // 过滤掉计费为0的项
        $this->assertCount(1, $priceTable);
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
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingCharge();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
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
            $entry->currency = $item['currency'];
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getLiveUnloadingCharge();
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
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('boxes->count')->andReturn($item['count']);
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingBoxes();
            if ($item['charge_base'] == 0) {
                $this->assertNull($chargeItem, "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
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
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $entry->shouldReceive('items->select->get->pluck->unique->count')->andReturn($item['count']);
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            if ($item['charge_base'] == 0) {
                $this->assertNull($chargeItem, "测试数据:" . json_encode($item));
            } else {
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
            }
        }
    }
}
