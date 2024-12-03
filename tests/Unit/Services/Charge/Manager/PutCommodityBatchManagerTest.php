<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\Commodity;
use App\Helper;
use App\Services\Charge\Manager\PutCommodityBatchManager;
use App\WarehouseStorageHistory;
use App\Warehouse;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorage;
use Illuminate\Support\Facades\Config;
use Mockery;
use App\User;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;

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
        $mock->chargeItemsPeriodically();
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
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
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
        $manager->getStorageCharge();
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
            Config::set('charge_manager',[
                'busyTime'=>[
                    Carbon::yesterday(),
                    Carbon::tomorrow()
                ]
            ]);
            $charge = $manager->extraCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
}
