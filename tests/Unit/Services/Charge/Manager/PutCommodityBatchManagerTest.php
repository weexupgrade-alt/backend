<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Helper;
use App\PutawayWarehouseCommodityBatch;
use App\Services\Business\Charge\Manager\PutCommodityBatchManager;
use App\Services\Business\Charge\Schedule\ScheduleCommodityStorage;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Config;
use Mockery;
use Tests\FeatureTestCase;

class PutCommodityBatchManagerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->user = User::find(80000);
        // 创建加元仓库
        $this->cad_warehouse = Warehouse::create([
            'currency' => Warehouse::CURRENCY_CAD
        ]);
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-charge-items-periodically
     * 测试周期扣费调用的费用
     */
    public function testChargeItemsPeriodically()
    {
        $methods = [
            'getStorageCharge',
            'extraCharge',
        ];
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $commodity = Mockery::mock(Commodity::class)->makePartial();
        $commodity->user_id = 80000;
        $warehousesStorageCommodity->commodity = $commodity;
        $putCommodityBatch->commodity = $commodity;
        $mock = $this->getMockBuilder(PutCommodityBatchManager::class)
            ->setMethods($methods)
            ->setConstructorArgs([$putCommodityBatch])
            ->getMock();
        foreach ($methods as $methodName) {
            $mock->expects($this->once())->method($methodName);
        }
        $mock->chargeItemsPeriodicallyParallel();
    }

    /**
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/CommodityStorage.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-put-commodity-storage-charge
     * 测试获取仓储费
     */
    public function testGetStorageCharge()
    {
        Carbon::setTestNow(Carbon::parse('2025-08-01'));
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE') as $item) {
            $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
            $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
            $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
            $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
            $user = Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $commodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象

            $history->released_at = null;
            $history->shouldReceive('isTransport')->andReturn(false);
            $storage->shouldReceive('currentHistory')->andReturn($history);
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
            $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
            $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);
            $putCommodityBatch->shouldReceive('getRawStorageChargeDiscount')->andReturn([]);
            $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscount')->andReturn([]);
            $warehousesStorageCommodity->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $warehousesStorageCommodity->currency = $item['currency'];
            $warehousesStorageCommodity->mounted_count = $item['mounted_count'];
            $warehousesStorageCommodity->warehouse_id = 1;
            $warehousesStorageCommodity->container = $storage;
            $commodity->user_id = 80000;
            $commodity->weight = $item['weight'];
            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $commodity->user = $user;
            $this->assertEquals($item['commodity_type'], $commodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($commodity->volume('m', 4), 4));
            $warehousesStorageCommodity->commodity = $commodity;
            $putCommodityBatch->commodity = $commodity;
            $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscountByPath')->andReturn($item['discount']);

            $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
                collect(array_fill(0, 1, $warehousesStorageCommodity))
            );
            $putCommodityBatch->currency = $item['currency'];
            $putCommodityBatch->warehouse_id = $item['currency'] == 'USD' ? 1 : $this->cad_warehouse->id;
            $putCommodityBatch->commodity = $commodity;

            $manager = new PutCommodityBatchManager($putCommodityBatch);
            $manager->setMeta(['warehouse_id' => $putCommodityBatch->warehouse_id]);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            $charge = $manager->getStorageCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-get-storage-charge-exception-in-twelve-hours
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInTwelveHours()
    {
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $warehousesStorageCommodity->last_executed_at = Carbon::now();
        $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$warehousesStorageCommodity]));
        $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);

        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours.');
        $manager->chargeItemsPeriodically();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-get-storage-charge-exception-in-already-released
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInAlreadyReleased()
    {
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$warehousesStorageCommodity]));
        $putCommodityBatch->shouldReceive('getRawStorageChargeDiscount');
        $commodity = Mockery::mock(Commodity::class)->makePartial();
        $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
        $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $history->released_at = Carbon::now();
        $history->shouldReceive('isTransport')->andReturn(false);
        $storage->shouldReceive('currentHistory')->andReturn($history);
        $warehousesStorageCommodity->container = $storage;
        $putCommodityBatch->commodity = $commodity;
        $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $commodity->user_id = 80000;
        $commodity->user = $user;
        $commodity->commodity = $commodity;
        $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);

        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $manager->setMeta(['warehouse_id' => 1]);
        $this->expectExceptionMessage('released_at storage found. itemId=' . $warehousesStorageCommodity->id);
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-extra-charge
     * 测试获取附加费
     */
    public function testExtraCharge()
    {
        Carbon::setTestNow(Carbon::parse('2025-08-01'));
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL') as $item) {
            $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
            $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
            $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
            $commodity = Mockery::mock(Commodity::class)->makePartial();
            $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
            $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
            $history->released_at = null;

            $history->shouldReceive('isTransport')->andReturn(false);
            $storage->shouldReceive('currentHistory')->andReturn($history);
            $putCommodityBatch->shouldReceive('getStorageChargeDiscount')->andReturn($item['discount']);
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $warehousesStorageCommodity->shouldReceive('getStorageBusySeasonAddtionChargeDiscount')->andReturn($item['discount']);
            $warehousesStorageCommodity->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $warehousesStorageCommodity->currency = $item['currency'];
            $warehousesStorageCommodity->mounted_count = $item['mounted_count'];
            $warehousesStorageCommodity->warehouse_id = 1;
            $warehousesStorageCommodity->container = $storage;
            $commodity->user_id = 80000;
            $commodity->weight = $item['weight'];
            $commodity->length = $item['length'];
            $commodity->width = $item['width'];
            $commodity->height = $item['height'];
            $this->assertEquals($item['commodity_type'], $commodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($commodity->volume('m', 4), 4));
            $warehousesStorageCommodity->commodity = $commodity;
            $putCommodityBatch->commodity = $commodity;
            $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
                collect(array_fill(0, 1, $warehousesStorageCommodity))
            );
            $putCommodityBatch->currency = $item['currency'];
            $putCommodityBatch->warehouse_id = $item['currency'] == 'USD' ? 1 : $this->cad_warehouse->id;
            $putCommodityBatch->commodity = $commodity;
            $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$warehousesStorageCommodity]));
            $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
            $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
            $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);
            $manager = new PutCommodityBatchManager($putCommodityBatch);
            $manager->setMeta(['warehouse_id' => $putCommodityBatch->warehouse_id]);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            Config::set('charge_manager', [
                'busyTime' => [
                    Carbon::yesterday(),
                    Carbon::tomorrow()
                ]
            ]);
            $charge = $manager->extraCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "TestData:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费时取仓库配置
     */
    public function testGetWarehouseStorageCharge()
    {
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
        $commodity = Mockery::mock(Commodity::class)->makePartial();
        $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
        $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象

        $history->released_at = null;
        $history->shouldReceive('isTransport')->andReturn(false);
        $storage->shouldReceive('currentHistory')->andReturn($history);
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $putCommodityBatch->shouldReceive('getRawStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('putOnDays')->andReturn(60);
        $warehousesStorageCommodity->currency = 'USD';
        $warehousesStorageCommodity->mounted_count = 100;
        $warehousesStorageCommodity->warehouse_id = 1;
        $warehousesStorageCommodity->container = $storage;
        $commodity->user_id = 80000;
        $commodity->weight = 10;
        $commodity->length = 10;
        $commodity->width = 10;
        $commodity->height = 10;
        $commodity->user = $user;
        $this->assertEquals('T_STD', $commodity->getCommodityType());
        $this->assertEquals(0.001, round($commodity->volume('m', 4), 4));
        $warehousesStorageCommodity->commodity = $commodity;
        $putCommodityBatch->commodity = $commodity;
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscountByPath')->andReturn(1);

        $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
            collect(array_fill(0, 1, $warehousesStorageCommodity))
        );
        $putCommodityBatch->currency = "USD";
        $putCommodityBatch->warehouse_id = 1;
        $putCommodityBatch->commodity = $commodity;

        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $manager->setMeta(['warehouse_id' => $putCommodityBatch->warehouse_id]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0, $charge->price()); // 免租期内
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费时生效时间
     */
    public function testGetStorageChargeInDifferentTime()
    {
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
        $commodity = Mockery::mock(Commodity::class)->makePartial();
        $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
        $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象

        $history->released_at = null;
        $history->shouldReceive('isTransport')->andReturn(false);
        $storage->shouldReceive('currentHistory')->andReturn($history);
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $putCommodityBatch->shouldReceive('getRawStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('putOnDays')->andReturn(60);
        $warehousesStorageCommodity->currency = 'USD';
        $warehousesStorageCommodity->mounted_count = 100;
        $warehousesStorageCommodity->warehouse_id = 1;
        $warehousesStorageCommodity->container = $storage;
        $commodity->user_id = 80000;
        $commodity->weight = 10;
        $commodity->length = 10;
        $commodity->width = 10;
        $commodity->height = 10;
        $commodity->user = $user;
        $this->assertEquals('T_STD', $commodity->getCommodityType());
        $this->assertEquals(0.001, round($commodity->volume('m', 4), 4));
        $warehousesStorageCommodity->commodity = $commodity;
        $putCommodityBatch->commodity = $commodity;
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscountByPath')->andReturn(1);

        $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
            collect(array_fill(0, 1, $warehousesStorageCommodity))
        );
        $putCommodityBatch->currency = "USD";
        $putCommodityBatch->warehouse_id = 2;
        $putCommodityBatch->commodity = $commodity;
        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $manager->setMeta(['warehouse_id' => $putCommodityBatch->warehouse_id]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);

        Carbon::setTestNow(Carbon::parse('2025-08-01'));
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0, $charge->price()); // 旧配置免租期内

        Carbon::setTestNow(Carbon::parse('2025-09-01'));
        $charge = $manager->getStorageCharge();
        $this->assertEquals(0.04, $charge->price()); // 新配置免租期外

        Carbon::setTestNow();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * @group test-get-storage-charge-exception-in-twelve-hours
     * 测试从用户面板获取仓储费
     */
    public function testGetStorageChargeFromUserPanel()
    {
        // @codingStandardsIgnoreStart
        $this->mockUserPanel(['getChargePackages' => ['return' => [
            [
                "name" => "仓储旺季附加费",
                "base" => 0,
                "discount" => null,
                "meta" => [
                    "length" => 26,
                    "width" => 18,
                    "height" => 8,
                    "weight" => 437,
                    "user_id" => 80050,
                    "barcode" => "8005006100",
                    "warehouse_code" => "IL1",
                    "commodity_type" => "T_STD",
                    "origin_price" => 0.1,
                    "message" => "",
                ],
            ],
            [
                "name" => "仓储费",
                "base" => 0,
                "discount" => null,
                "meta" => [
                    "log_meta" => [
                        [
                            "length" => 26,
                            "width" => 18,
                            "height" => 8,
                            "weight" => 437,
                            "origin_volume" => 0.003744,
                            "commodity_type" => "T_STD",
                            "user_id" => 80050,
                            "warehouse_id" => 1,
                            "volume" => 0.004,
                            "count" => 26,
                            "total_volume" => 0.104,
                            "put_on_days" => 263,
                            "origin_price" => 1.5,
                            "discount" => "0",
                            "charge" => 0.156,
                            "final_charge" => 0,
                            "start_paid_at" => "2024-11-30",
                            "detail" => "单商品原始体积（立方米）： 0.003744, 单商品计算后体积 : ceil(0.003744 *1000) / 1000 = 0.004, 总体积： ceil(0.004 * 26) =  0.104 ,金额计算 round(1.5 * 0.104 ,2) = 0.156",
                        ],
                    ],
                    "message" => "8005006100, 在IL1, 2024-11-30~2025-08-19, 数量:26, 仓租:0",
                    "eng_message" => "8005006100, At IL1, 2024-11-30~2025-08-19, Count: 26, Storage Charge: 0",
                ],
            ],
        ]]]);
        // @codingStandardsIgnoreEnd
        $putCommodityBatch = Mockery::mock(PutawayWarehouseCommodityBatch::class)->makePartial();
        $warehousesStorageCommodity = Mockery::mock(WarehouseStorageBoxCommodity::class)->makePartial();
        $schedule = Mockery::mock(ScheduleCommodityStorage::class)->makePartial();
        $commodity = Mockery::mock(Commodity::class)->makePartial();
        $storage = Mockery::mock(WarehouseStorage::class)->makePartial();
        $history = Mockery::mock(WarehouseStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象

        $history->released_at = null;
        $history->shouldReceive('isTransport')->andReturn(false);
        $storage->shouldReceive('currentHistory')->andReturn($history);
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $storage->shouldReceive('getMutatedAttributes')->andReturn([]);
        $commodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getMutatedAttributes')->andReturn([]);
        $putCommodityBatch->shouldReceive('getRawStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscount')->andReturn([]);
        $warehousesStorageCommodity->shouldReceive('putOnDays')->andReturn(60);

        $warehousesStorageCommodity->container = $storage;
        $warehousesStorageCommodity->commodity = $commodity;
        $putCommodityBatch->commodity = $commodity;
        $warehousesStorageCommodity->shouldReceive('getStorageChargeDiscountByPath')->andReturn(null);

        $putCommodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
            collect(array_fill(0, 1, $warehousesStorageCommodity))
        );
        $putCommodityBatch->currency = "USD";
        $putCommodityBatch->warehouse_id = 2;
        $putCommodityBatch->commodity = $commodity;
        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $manager->setMeta(['warehouse_id' => $putCommodityBatch->warehouse_id]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);

        $charge = $manager->chargeItemsPeriodically();
        $this->assertEmpty($charge);
    }
}
