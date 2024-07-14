<?php

namespace Tests\Unit\Services\Charge\Manager;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Services\Charge\Manager\BulkPutCommodityBatchManager;
use App\Services\Charge\Schedule\ScheduleBulkPutCommodityBatch;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Mockery;
use Tests\FeatureTestCase;

class BulkPutCommodityBatchManagerTest extends FeatureTestCase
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
     * 获取测试数据
     */
    public function getChargeTestData($name)
    {
        $filePath = 'tests/files/ChargeManager/BulkCommodityStorage.csv';
        $data = Helper::readCsv($filePath);
        return collect($data)->where('name', $name)->toArray();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费
     */
    public function testGetStorageCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE') as $item) {
            $schedule = Mockery::mock(ScheduleBulkPutCommodityBatch::class)->makePartial();
            $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
            $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
            $bulkCommodity = Mockery::mock(BulkCommodity::class)->makePartial();
            $storageHistory = Mockery::mock(BulkStorageHistory::class)->makePartial();
            $user = Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('getBulkStorageDiscount')->andReturn($item['discount']);
            $user->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $bulkCommodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $bulkCommodity->user_id = 80000;
            $bulkCommodity->weight = $item['weight'];
            $bulkCommodity->length = $item['length'];
            $bulkCommodity->width = $item['width'];
            $bulkCommodity->height = $item['height'];
            $bulkCommodity->user = $user;
            $container = Mockery::mock(BulkWarehouseStorage::class)->makePartial();
            $belongsToContainer = Mockery::mock(BelongsTo::class);
            $belongsToContainer->shouldReceive('getResults')->andReturn($container);
            $storageBoxItem->shouldReceive('container')->andReturn($belongsToContainer);
            $container->shouldReceive('currentHistory')->andReturn($storageHistory);
            $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $storageBoxItem->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $storageBoxItem->mounted_count = $item['mounted_count'];
            $storageBoxItem->commodity = $bulkCommodity;
            $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
                collect(array_fill(0, $item['items_count'], $storageBoxItem))
            );
            $commodityBatch->currency = $item['currency'];
            $commodityBatch->warehouse_id = $item['currency'] == 'USD' ? 1 : $this->cad_warehouse->id;
            $commodityBatch->commodity = $bulkCommodity;
            $this->assertEquals($item['commodity_type'], $bulkCommodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($bulkCommodity->volume('m', 4), 4));
            $manager = new BulkPutCommodityBatchManager($commodityBatch);
            $manager->setMeta(['warehouse_id' => $commodityBatch->warehouse_id]);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            $charge = $manager->getStorageCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInTwelveHours()
    {
        $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
        $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
        $storageBoxItem->last_executed_at = Carbon::now();
        $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$storageBoxItem]));
        $manager = new BulkPutCommodityBatchManager($commodityBatch);
        $manager->setMeta(['warehouse_id' => $commodityBatch->warehouse_id]);
        $this->expectExceptionMessage('last_paid_at was executed in 12 hours. itemId=');
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费异常
     */
    public function testGetStorageChargeExceptionInDifferentId()
    {
        $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
        $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
        $storageBoxItem->id = 12345;
        $commodityBatch->commodity_id = 54321;
        $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$storageBoxItem]));
        $manager = new BulkPutCommodityBatchManager($commodityBatch);
        $this->expectExceptionMessage('boxItem commodity_id not equal to batch commodity_id. itemId=');
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费储位已释放异常
     */
    public function testGetBoxItemChargeAlreadyReleasedException()
    {
        $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
        $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
        $bulkCommodity = Mockery::mock(BulkCommodity::class)->makePartial();
        $storageHistory = Mockery::mock(BulkStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getBulkStorageDiscount');
        $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $bulkCommodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$storageBoxItem]));
        $container = Mockery::mock(BulkWarehouseStorage::class)->makePartial();
        $belongsToContainer = Mockery::mock(BelongsTo::class);
        $belongsToContainer->shouldReceive('getResults')->andReturn($container);
        $storageBoxItem->shouldReceive('container')->andReturn($belongsToContainer);
        $container->shouldReceive('currentHistory')->andReturn($storageHistory);
        $storageHistory->released_at = Carbon::now();
        $bulkCommodity->user_id = 80000;
        $bulkCommodity->user = $user;
        $commodityBatch->commodity = $bulkCommodity;
        $manager = new BulkPutCommodityBatchManager($commodityBatch);
        $manager->setMeta(['warehouse_id' => 1]);
        $this->expectExceptionMessage('released_at bulk storage found. itemId=');
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费转运储位异常
     */
    public function testGetBoxItemChargeIsTransportException()
    {
        $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
        $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
        $bulkCommodity = Mockery::mock(BulkCommodity::class)->makePartial();
        $storageHistory = Mockery::mock(BulkStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getBulkStorageDiscount');
        $storageHistory->shouldReceive('isTransport')->andReturn(true);
        $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $bulkCommodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$storageBoxItem]));
        $container = Mockery::mock(BulkWarehouseStorage::class)->makePartial();
        $belongsToContainer = Mockery::mock(BelongsTo::class);
        $belongsToContainer->shouldReceive('getResults')->andReturn($container);
        $storageBoxItem->shouldReceive('container')->andReturn($belongsToContainer);
        $container->shouldReceive('currentHistory')->andReturn($storageHistory);
        $bulkCommodity->user_id = 80000;
        $bulkCommodity->user = $user;
        $commodityBatch->commodity = $bulkCommodity;
        $manager = new BulkPutCommodityBatchManager($commodityBatch);
        $manager->setMeta(['warehouse_id' => 1]);
        $this->expectExceptionMessage("Bulk storage charge of box item can't be from transport container. itemId=");
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取仓储费上架数量为空异常
     */
    public function testGetBoxItemChargeEmptyMountedException()
    {
        $schedule = Mockery::mock(ScheduleBulkPutCommodityBatch::class)->makePartial();
        $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
        $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
        $bulkCommodity = Mockery::mock(BulkCommodity::class)->makePartial();
        $storageHistory = Mockery::mock(BulkStorageHistory::class)->makePartial();
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('getBulkStorageDiscount');
        $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $bulkCommodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
        $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(collect([$storageBoxItem]));
        $container = Mockery::mock(BulkWarehouseStorage::class)->makePartial();
        $belongsToContainer = Mockery::mock(BelongsTo::class);
        $belongsToContainer->shouldReceive('getResults')->andReturn($container);
        $storageBoxItem->shouldReceive('container')->andReturn($belongsToContainer);
        $container->shouldReceive('currentHistory')->andReturn($storageHistory);
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $storageBoxItem->mounted_count = 0;
        $bulkCommodity->user_id = 80000;
        $bulkCommodity->user = $user;
        $commodityBatch->commodity = $bulkCommodity;
        $manager = new BulkPutCommodityBatchManager($commodityBatch);
        $manager->setMeta(['warehouse_id' => 1]);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $this->expectExceptionMessage("bulk item mounted_count is 0");
        $manager->getStorageCharge();
    }

    /**
     * @group Unit/Services/Charge/Manager
     * 测试获取附加费
     */
    public function testExtraCharge()
    {
        foreach ($this->getChargeTestData('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL') as $item) {
            $schedule = Mockery::mock(ScheduleBulkPutCommodityBatch::class)->makePartial();
            $commodityBatch = Mockery::mock(BulkWarehousesPutCommodityBatch::class)->makePartial();
            $storageBoxItem = Mockery::mock(BulkStorageBoxItem::class)->makePartial();
            $bulkCommodity = Mockery::mock(BulkCommodity::class)->makePartial();
            $storageHistory = Mockery::mock(BulkStorageHistory::class)->makePartial();
            $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
            $bulkCommodity->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $bulkCommodity->user_id = 80000;
            $bulkCommodity->weight = $item['weight'];
            $bulkCommodity->length = $item['length'];
            $bulkCommodity->width = $item['width'];
            $bulkCommodity->height = $item['height'];
            $storageBoxItem->shouldReceive('getStorageBusySeasonAddtionChargeDiscount')->andReturn($item['discount']);
            $storageBoxItem->shouldReceive('container->currentHistory')->andReturn($storageHistory);
            $storageBoxItem->shouldReceive('getMutatedAttributes')->andReturn([]); // 写 log 时 json_encode 对象
            $storageBoxItem->shouldReceive('putOnDays')->andReturn($item['put_on_days']);
            $storageBoxItem->mounted_count = $item['mounted_count'];
            $storageBoxItem->commodity = $bulkCommodity;
            $commodityBatch->shouldReceive('chargeableBoxItems')->andReturn(
                collect(array_fill(0, $item['items_count'], $storageBoxItem))
            );
            $commodityBatch->currency = $item['currency'];
            $commodityBatch->warehouse_id = $item['currency'] == 'USD' ? 1 : $this->cad_warehouse->id;
            $commodityBatch->commodity = $bulkCommodity;
            $this->assertEquals($item['commodity_type'], $bulkCommodity->getCommodityType());
            $this->assertEquals($item['commodity_volume'], round($bulkCommodity->volume('m', 4), 4));
            $manager = new BulkPutCommodityBatchManager($commodityBatch);
            $manager->setMeta(['warehouse_id' => $commodityBatch->warehouse_id]);
            $this->setPrivateValue($manager, 'scheduleService', $schedule);
            $this->setPrivateValue($manager, 'busyTime', [
                Carbon::yesterday(),
                Carbon::tomorrow()
            ]);
            $charge = $manager->extraCharge();
            $this->assertEquals($item['charge_base'], $charge->price(), "测试数据:" . json_encode($item));
        }
    }
}
