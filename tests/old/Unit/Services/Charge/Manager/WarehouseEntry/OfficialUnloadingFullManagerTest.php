<?php

namespace Tests\old\Unit\Services\Charge\Manager;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager;
use App\Services\Internal\Notify\Feishu;
use Mockery;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OfficialUnloadingFullManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }
    public function getChargeTestData($name)
    {
        $filePath = 'tests/old/files/ChargeManager/WarehouseEntry/OfficialUnloadingFull.csv';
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
        // SKU 少于 3
        $mock = Mockery::mock();
        $box = Mockery::mock();
        $mock->shouldReceive('select->get->pluck->unique->count')->andReturn(2);
        $mock->shouldReceive('sum')->andReturn(2);
        $box->shouldReceive('items')->andReturn($mock);
        $entry->boxes = [$box];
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


        // 普通用户，单个箱子，SKU数3，超过2，有卸柜SKU附加费
        $entry->user_id = 80000;
        $mock = Mockery::mock();
        $box = Mockery::mock();
        $mock->shouldReceive('select->get->pluck->unique->count')->andReturn(3);
        $mock->shouldReceive('sum')->andReturn(3);
        $box->shouldReceive('items')->andReturn($mock);
        $entry->boxes = [$box];
        $isZeroPermitted = $manager->isZeroPermitted();
        $this->assertEquals(false, $isZeroPermitted);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试生成扣费备注
     */
    public function testExecuteChargeAtOnce()
    {
        $entry = Mockery::mock(InboundOrder::class)->makePartial();
        $entry->container_standard = '20GP';
        $entry->currency = 'USD';
        $manager = new FakeOfficialUnloadingFullManager($entry);
        $manager->setPriceTable([
            'items' => [
                [
                    'name' => '卸柜SKU附加费',
                    'logMeta' => ['boxes' => [
                        ['box_id' => 1,'charge_status' => false],
                        ['box_id' => 2,'charge_status' => false],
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
            $this->assertStringContainsString('货柜类型20GP扣费', $message);
            $this->assertStringContainsString('箱号:3多SKU清点扣费', $message);
        });
        $manager->executeChargeAtOnce();
    }
}

class FakeOfficialUnloadingFullManager extends UnloadingFullManager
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
