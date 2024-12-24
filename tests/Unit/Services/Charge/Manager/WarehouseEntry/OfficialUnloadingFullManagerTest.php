<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\Services\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager;
use Mockery;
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
     * 测试一次扣费调用的费用
     */
    public function chargeItemsAtOnceUserPanel()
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
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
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
                // 不计算该价格时，不返回 ChargeItem
                $this->assertNull($chargeItem, "测试数据:" . json_encode($item));
            } else {
                // 实际计算时是单价 * 超出箱数，此处比较的 charge_base 是计算后的价格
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
                // 不计算该价格时，不返回 ChargeItem
                $this->assertNull($chargeItem, "测试数据:" . json_encode($item));
            } else {
                // 实际计算时是单价 * 超出品类（商品）数，此处比较的 charge_base 是计算后的价格
                $this->assertEquals($item['charge_base'], $chargeItem->price(), "测试数据:" . json_encode($item));
            }
        }
    }
}
