<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager;
use Carbon\Carbon;
use Mockery;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
            $entry = Mockery::mock(InboundOrder::class)->makePartial();
            $entry->container_standard = $item['container_standard'];
            $entry->currency = $item['currency'];
            $box = Mockery::mock(InboundOrderBox::class);
            $mock = Mockery::mock();
            $mock->shouldReceive('select->get->pluck->unique->count')->andReturn($item['skus_count']);
            $mock->shouldReceive('sum')->andReturn($item['items_count']);
            $box->shouldReceive('items')->andReturn($mock);
            $entry->boxes = [$box];
            $manager = new UnloadingFullManager($entry);
            $chargeItem = $manager->getUnloadingSkus();
            $this->assertEquals($item['charge_base'], $chargeItem->price(), "TestData:" . json_encode($item));
        }
    }
    /**
     * @group Unit/Services/Charge/Manager
     * 测试生成扣费备注
     */
    public function testExecuteChargeAtOnce()
    {
        $entry = Mockery::mock(InboundOrder::class)->makePartial();
        $entry->container_standard = '40GP';
        $entry->currency = 'USD';
        $manager = new FakeThirdPartyUnloadingFullManager($entry);
        $manager->setPriceTable([
            'items' => [
                [
                    'name' => '卸柜SKU附加费',
                    'logMeta' => ['boxes' => [
                        ['box_id' => 1,'charge_status' => false],
                        ['box_id' => 2,'charge_status' => true],
                        ['box_id' => 3,'charge_status' => true],
                    ]]
                ],
                [
                    'name' => '卸柜费',
                    'logMeta' => []
                ]
            ]
        ]);
        $manager->setTestFunc(function ($message) {
            $this->assertStringContainsString('货柜类型40GP扣费', $message);
            $this->assertStringContainsString('箱号:2,3多SKU清点扣费', $message);
        });
        $manager->executeChargeAtOnce();
    }
}

class FakeThirdPartyUnloadingFullManager extends UnloadingFullManager
{
    private $testFunc;
    /**
     * 重写executeAtomicCharge方法，校验传参
     */
    public function executeAtomicCharge($totalPrice, $message, $orderId = null, $tracking = null, $meta = null, $force = false)
    {
        if (is_callable($this->testFunc)) {
            return call_user_func($this->testFunc, $message);
        }
    }
    public function getPackageNameMap($model)
    {
        return 'official_full';
    }
    public function priceTable()
    {
        return $this->priceTable;
    }
    public function totalPrice()
    {
        return 0;
    }
    public function setTestFunc($func)
    {
        $this->testFunc = $func;
    }
    public function setPriceTable($priceTable)
    {
        $this->priceTable = $priceTable;
    }
}
// @codingStandardsIgnoreEnd
