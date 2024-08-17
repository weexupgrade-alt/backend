<?php

namespace Http\Controllers\Admin\WarehouseStorageTakeController;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTaskLog;
use App\Services\Lock\SimpleRoughLock;
use App\StorageBox;
use App\StorageHistory;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CommodityToBulkCommodityTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs()->andReturn(null);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
    }

    /**
     * @group CommodityToBulkCommodityTest-testClientBaseDataSuccess
     */
    public function testClientBaseDataSuccess()
    {
        $warehouseId = 1;
        //构建商品、储位、上架批次
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000,
            ])->id
        ]);

        $commodityContainer = WarehousesStorage::where('warehouse_id', $warehouseId)->first();
        $commodityContainer->commodity_id = $commodity->id;
        $commodityContainer->storage_area = Warehouse::AREA_RACK;
        $commodityContainer->save();

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $warehouseId,
            'commodity_id' => $commodity->id,
            'container_id' => $commodityContainer->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityContainer->take_batch_id = $batch->id;
        $commodityContainer->take_batch_time = $batch->put_on_at;
        $commodityContainer->save();

        $commodity->addWarehouseMountedCount(100, $warehouseId);

        // 创建小转大任务单
        $url = route('home.commodities.change-type', [
            'id' => $commodity->id,
        ]);
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
            'newBarCode' => $commodity->barCode,
            'warehouseId' => 1,
        ]);
        $response->assertOk();

        // 查看任务单
        $task = WarehouseStorageTask::query()->where('source_id', $commodity->id)->orderByDesc('id')->first();
        $this->assertNotNull($task);
        $taskCheck = [
            'warehouse_id' => $task->warehouse_id,
            'commodity_id' => $task->commodity_id,
            'user_id' => $task->user_id,
            'source_id' => $task->source_id,
            'source_type' => $task->source_type,
        ];
        $this->assertEquals([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'source_id' => $commodity->id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
        ], $taskCheck);
    }

    /**
     * @group  CommodityToBulkCommodityTest-testHostBaseDataSuccess
     */
    public function testHostBaseDataSuccess()
    {
        $warehouseId = 1;
        //构建商品、储位、上架批次
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $commodityContainer = WarehousesStorage::where('warehouse_id', $warehouseId)->first();
        $commodityContainer->commodity_id = $commodity->id;
        $commodityContainer->storage_area = Warehouse::AREA_RACK;
        $commodityContainer->save();

        factory(StorageBox::class)->create([
            'container_id' => $commodityContainer->id,
        ]);
        factory(StorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehousesStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $commodityContainer->id,
        ]);

        $now = Carbon::now();
        $batch = factory(WarehousesStorageCommodity::class, 2)->create([
            'count' => 5,
            'mounted_count' => 5,
            'user_id' => $warehouseId,
            'commodity_id' => $commodity->id,
            'container_id' => $commodityContainer->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => $now->addMinutes(10),
        ]);
        $commodityContainer->take_batch_id = $batch->first()->id;
        $commodityContainer->take_batch_time = $batch->first()->put_on_at;
        $commodityContainer->save();

        $commodity->addWarehouseMountedCount(10, $warehouseId);

        //创建小转大任务单
        $data = $commodity->toArray();
        $attributes = Commodity::changeAbleColumns();

        // 筛选能够作为转化参数的数据
        $data = array_filter($data, function ($v, $key) use ($attributes) {
            return in_array($key, $attributes);
        }, ARRAY_FILTER_USE_BOTH);
        $bulkCommodity = new BulkCommodity($data);
        $bulkCommodity->barCode = $commodity->barCode;
        $bulkCommodity->save();

        $task = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'source_id' => $commodity->id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'count' => 10,
        ]);
        $task->status = WarehouseStorageTask::STATUS_DRAFT;
        $task->save();
        factory(WarehouseStorageTaskLog::class)->create([
            'meta' => ['warehouse_id' => 1, 'new_barCode' => $commodity->barCode, 'commodity_id' => $commodity->id],
            'task_id' => $task->id
        ]);
        $taskId = $task->id;

        // 去除锁，只要证明在创建任务的时候可以创建成功即可
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $url = route('admin.storage-task.show', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();

        $url = route('admin.storage-task.start', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->post($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);

        //小包有下架清单
        $this->assertNotNull($content['data']['backlogs']);
        //大宗有推荐储位
        $this->assertNotNull($content['data']['shelves']['shelvesStorageInfo']);
        //首次上架推荐一个全新的密集区储位
        $shelvesStorageInfo = $content['data']['shelves']['shelvesStorageInfo'];
        $this->assertEquals(count($shelvesStorageInfo), 1);
        $storage = $shelvesStorageInfo[0];
        $this->assertEquals('stack', $storage['storage_area']);
        $this->assertEquals(true, $storage['isNewStorage']);
        $this->assertEquals(false, $storage['is_transport']);

        //完成小转大任务
        $url = route('admin.storage-task.finish-commodity', [
            'id' => $taskId,
        ]);
        $params = [
            'shelves_data' => [
                [
                    'storage_area' => $storage['storage_area'],
                    'container_id' => $storage['container_id'],
                    'count' => 10,
                    'maxcount' => '300',
                ]
            ]
        ];
        $response = $this->adminSignIn()->post($url, $params);
        $response->assertOk();

        //检查任务状态
        $task->refresh();
        $this->assertEquals('finished', $task->status);

        //验证小转大库存数据
        $bulkCommodityContainer = BulkWarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'container_id' => $storage['container_id'],
            'storage_area' => $storage['storage_area'],
            'commodity_id' => $bulkCommodity->id,
        ])->first();
        // 小包少了10库存， 大宗多了10库存
        $this->assertEquals($bulkCommodityContainer->getTotalMountedCountAttribute(), 10);
        $this->assertEquals($commodityContainer->refresh()->total_mounted_count, 0);
        // 小包的 total_mounted_count 也成功更新了
        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, 0);

        //检查出入库日志
        $log = WarehouseInventoryLog::query()->where(['commodity_id' => $commodity->id])->orderByDesc('created_at')->get();
        $this->assertGreaterThanOrEqual(2, $log->count());
        // 断言第一条和第二条，request_id相同
        $this->assertEquals($log[0]->request_id, $log[1]->request_id);

        $bulkLog = BulkWarehouseInventoryLog::query()->where(['commodity_id' => $bulkCommodity->id])->orderByDesc('created_at')->get();
        $this->assertGreaterThanOrEqual(1, $bulkLog->count());
        $this->assertEquals(10, $bulkLog[0]->after_quantity);

        //验证大宗的上架时间
        $storageCommodity = $bulkCommodityContainer->storageCommodity;
        $this->assertNotNull($storageCommodity);
        $batchSort = $batch->sortBy('put_on_at');
        $this->assertEquals($storageCommodity[0]['put_on_at'], (string)$batchSort->first()->put_on_at);
    }

    /**
     * 验证小转大 第一步返回的大宗上架推荐储位
     * @group CommodityToBulkCommodityTest-testHostMultiPutDataSuccess
     */
    public function testHostMultiPutDataSuccess()
    {
        $warehouseId = 1;
        //构建商品、储位、上架批次
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $commodityContainer = WarehousesStorage::where('warehouse_id', $warehouseId)->first();
        $commodityContainer->commodity_id = $commodity->id;
        $commodityContainer->storage_area = Warehouse::AREA_RACK;
        $commodityContainer->maxcount = 200;
        $commodityContainer->is_full = false;
        $commodityContainer->save();

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $warehouseId,
            'commodity_id' => $commodity->id,
            'container_id' => $commodityContainer->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityContainer->take_batch_id = $batch->id;
        $commodityContainer->take_batch_time = $batch->put_on_at;
        $commodityContainer->save();

        $commodity->addWarehouseMountedCount(100, $warehouseId);

        //创建小转大任务单
        $data = $commodity->toArray();
        $attributes = Commodity::changeAbleColumns();

        // 筛选能够作为转化参数的数据
        $data = array_filter($data, function ($v, $key) use ($attributes) {
            return in_array($key, $attributes);
        }, ARRAY_FILTER_USE_BOTH);
        $bulkCommodity = new BulkCommodity($data);
        $bulkCommodity->barCode = $commodity->barCode;
        $bulkCommodity->save();

        //占据3个储位
        $commodityContainerLists = WarehousesStorage::query()->where([
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
        ])->whereNull('commodity_id')->orderByDesc('id')->limit(3)->get();
        foreach ($commodityContainerLists as $container) {
            $container->commodity_id = $bulkCommodity->id;
            $container->storage_area = Warehouse::AREA_STACK;
            $container->maxcount = 200;
            $container->is_full = false;
            $container->save();

            factory(WarehousesStorageCommodity::class)->create([
                'count' => 200,
                'mounted_count' => 195,
                'user_id' => $warehouseId,
                'commodity_id' => $bulkCommodity->id,
                'container_id' => $container->container_id,
                'warehouse_id' => $warehouseId,
                'released_at' => null,
                'storage_area' => Warehouse::AREA_STACK,
            ]);
        }

        $task = factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'source_id' => $commodity->id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'count' => 20,
        ]);
        $task->status = WarehouseStorageTask::STATUS_DRAFT;
        $task->save();
        factory(WarehouseStorageTaskLog::class)->create([
            'meta' => ['warehouse_id' => 1, 'new_barCode' => $commodity->barCode, 'commodity_id' => $commodity->id],
            'task_id' => $task->id
        ]);
        $taskId = $task->id;

        // 去除锁，只要证明在创建任务的时候可以创建成功即可
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $url = route('admin.storage-task.start', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->post($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);

        //小包有下架清单
        $this->assertNotNull($content['data']['backlogs']);
        //大宗有推荐储位
        $this->assertNotNull($content['data']['shelves']['shelvesStorageInfo']);
        //返回4个储位，3个历史储位，1个全新储位
        $shelvesStorageInfo = $content['data']['shelves']['shelvesStorageInfo'];
        $this->assertEquals(count($shelvesStorageInfo), 4);
        $newShelves = $oldShelves = [];
        foreach ($shelvesStorageInfo as $info) {
            if (!$info['isNewStorage'] && $bulkCommodity->id == $info['commodity_id']) {
                $oldShelves[] = $info;
            } else {
                $newShelves[] = $info;
            }
        }
        $this->assertEquals(3, count($oldShelves));
        $this->assertEquals(1, count($newShelves));
    }
}
