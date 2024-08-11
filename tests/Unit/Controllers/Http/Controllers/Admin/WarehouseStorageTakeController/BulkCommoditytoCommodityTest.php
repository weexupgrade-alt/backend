<?php

namespace Http\Controllers\Admin\WarehouseStorageTakeController;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Services\Lock\SimpleRoughLock;
use App\StorageBox;
use App\UniqueCommodity;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\Assert;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkCommoditytoCommodityTest extends TestCase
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
     * @test
     * @group test-ordinary-bulk-commodity-tray-put-away
     */
    public function testOrdinaryBulkCommodityTrayPutAway()
    {
        // 开始整理数据， 好多数据需要整理，
        // 整理出来一个大宗的商品
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000,
            ])->id
        ]);
        // 首先拿取一个大宗储位
        $bulkStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'source' => 'bulk_warehouse_entry',
            'type' => 'box',
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'is_transport' => false,
        ]);

        // 整理出来一个储位的箱子
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkStorage->id,
            'tracking_no' => 'zxczxczxc',
        ]);
        // 整理大宗储位箱子里面的item
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_type' => BulkCommodity::class,
            'commodity_id' => $bulkCommodity->id,
            'count' => 100,
            'box_id' => $box->id,
            'mounted_count' => 100,
            'put_on_at' => '2008-08-08 08:08:08',
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $bulkStorage->container_id,
            'user_id' => 80000,
        ]);
        $bulkStorage->take_batch_id = $boxItem->id;
        $bulkStorage->take_batch_time = $boxItem->put_on_at;
        $bulkStorage->save();

        $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        // 创建一个密集区储位
        factory(WarehousesStorage::class)->create([

        ]);
        // 查找一个流通区储位
        factory(WarehousesStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => 1,
            'container_id' => 11,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_TRAY
        ]);
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('container_id', 11)
            ->first();
        // 假设储位有了最老批次，主要为了后面验证，大转小过来，会更新到储位的最老批次
        $storage->take_batch_id = 1;
        $storage->take_batch_time = now();
        $storage->save();

        // 创建大转小任务单
        $url = route('bulk.commodities.change-type', [
            'id' => $bulkCommodity->id,
        ]);

        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
            'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        $response->assertOk();

        // 查看任务单
        $content = json_decode($response->content(), true);
        $taskId = $content['data']['id'];
        $task = WarehouseStorageTask::query()->find($taskId);

        // 去除锁，只要证明在创建任务的时候可以创建成功即可
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        // 退出登陆
        auth()->logout();
        // 登陆管理员
        $this->adminSignIn();
        // 查看一下任务详情
        $url = route('admin.storage-task.show', [
            'id' => $taskId,
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 开始执行任务，拿取推荐储位数据
        $url = route('admin.storage-task.start', [
            'id' => $taskId
        ]);

        $response = $this->adminSignIn()->post($url);
        $response->assertOk();

        // 看下任务状态
        $task->refresh();
        $this->assertEquals(WarehouseStorageTask::STATUS_STARTING, $task->status);

        // 继续走上架流程
        $url = route('admin.storage-task.finish-bulk-commodity', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->post($url, [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 10,
                    'maxcount' => '30',
                ]
            ]
        ]);
//        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 查看任务状态
        $task->refresh();
        $this->assertEquals(WarehouseStorageTask::STATUS_FINISHED, $task->status);

        // 新增验证， 大宗产品库存是否 -1
        // 看下现在大宗的商品库存
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodity->id])->get();
        // 查看小包商品是否成功创建
        $commodity = Commodity::query()
            ->where('SKU', $bulkCommodity->SKU)
            ->where('user_id', 80000)
            ->first();
        $this->assertNotEmpty($commodity);

        //验证小包产品库存是否正常+1
        $warehousesStorageCommoditys = WarehousesStorageCommodity::query()->where(['commodity_id' => $commodity->id])->get();
        $count = $warehousesStorageCommoditys->sum('mounted_count');
        $this->assertEquals(10, $count);

        //验证小包产品出入库日志上架总数
        $log = WarehouseInventoryLog::query()
            ->where([
                'commodity_id' => $commodity->id,
                'user_id' => 80000,
                'warehouse_id' => 1
            ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals(10, $log[0]["total_quantity"]);
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->first()->container_type);
    }

    /**
     * @test
     * @group test-bulk-commodity-to-commodity-ok
     * @return void
     */
    public function testBulkCommodityToCommoditySuccess()
    {
        // 测试加上一个锁，看下是否会正常报错
        $lock = 'LOCKS:SimpleRoughLock:' . SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING;
        $res = Redis::set($lock, date('Y-m-d H:i:s'));
        Redis::expire($lock, 10);//设置超时时间

        try {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        } catch (\Throwable $e) {
            // 说明扣费期间触发一个校验会报错，ok， 继续去实验创建一个大转小是否会报错
            $this->assertEquals('系统正在对该功能进行锁定中，请稍后再试。', $e->getMessage());
        }

        // 开始整理数据， 好多数据需要整理，
        // 整理出来一个大宗的商品
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000,
            ])->id
        ]);
        // 首先拿取一个大宗储位
        $bulkStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'source' => 'bulk_warehouse_entry',
            'type' => 'box',
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'is_transport' => false,
        ]);

        // 整理出来一个储位的箱子
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkStorage->id,
            'tracking_no' => 'zxczxczxc',
        ]);
        // 整理大宗储位箱子里面的item
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_type' => BulkCommodity::class,
            'commodity_id' => $bulkCommodity->id,
            'count' => 100,
            'box_id' => $box->id,
            'mounted_count' => 100,
            'put_on_at' => '2008-08-08 08:08:08',
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $bulkStorage->container_id,
            'user_id' => 80000,
        ]);
        $bulkStorage->take_batch_id = $boxItem->id;
        $bulkStorage->take_batch_time = $boxItem->put_on_at;
        $bulkStorage->save();

        $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        // 查找一个流通区储位
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 假设储位有了最老批次，主要为了后面验证，大转小过来，会更新到储位的最老批次
        $storage->take_batch_id = 1;
        $storage->take_batch_time = now();
        $storage->save();

        // 记录大宗的产品变动前数量
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodity->id])->get();
        $beforeBulkCount = $bulkStorageBoxItems->sum('mounted_count');
        // 创建大转小任务单
        $url = route('bulk.commodities.change-type', [
            'id' => $bulkCommodity->id,
        ]);

        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
            'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        $response->assertOk();

        // 查看任务单
        $content = json_decode($response->content(), true);
        $taskId = $content['data']['id'];

        $task = WarehouseStorageTask::query()->find($taskId);
        $this->assertEquals($bulkCommodity->id, $task->commodity_id);
        $this->assertEquals(10, $task->count);

        // 去除锁，只要证明在创建任务的时候可以创建成功即可
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        // 退出登陆
        auth()->logout();
        // 登陆管理员
        $this->adminSignIn();
        // 查看一下任务详情
        $url = route('admin.storage-task.show', [
            'id' => $taskId,
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 开始执行任务，拿取推荐储位数据
        $url = route('admin.storage-task.start', [
            'id' => $taskId
        ]);

        $response = $this->adminSignIn()->post($url);
        $response->assertOk();

        $response->assertSee('backlogs');
        $response->assertSee('shelvesStorageInfo');

        // 看下任务状态
        $task->refresh();
        $this->assertEquals(WarehouseStorageTask::STATUS_STARTING, $task->status);

        // 继续走上架流程
        $url = route('admin.storage-task.finish-bulk-commodity', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->post($url, [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => '30',
                ]
            ]
        ]);
        $response->assertOk();

        // 查看任务状态
        $task->refresh();
        $this->assertEquals(WarehouseStorageTask::STATUS_FINISHED, $task->status);

        // 新增验证， 大宗产品库存是否 -1
        // 看下现在大宗的商品库存
        $bulkStorageBoxItems = BulkStorageBoxItem::where(['commodity_id' => $bulkCommodity->id])->get();
        $afterBulkCount = $bulkStorageBoxItems->sum('mounted_count');
        $this->assertEquals($afterBulkCount, $beforeBulkCount - 10);
        // 查看小包商品是否成功创建
        $commodity = Commodity::query()
            ->where('SKU', $bulkCommodity->SKU)
            ->where('user_id', 80000)
            ->first();
        $this->assertNotEmpty($commodity);

        //验证小包产品库存是否正常+1
        $warehousesStorageCommoditys = WarehousesStorageCommodity::query()->where(['commodity_id' => $commodity->id])->get();
        $count = $warehousesStorageCommoditys->sum('mounted_count');
        $this->assertEquals(10, $count);

        //验证小包产品出入库日志上架总数
        $log = WarehouseInventoryLog::query()->
            where([
                'commodity_id' => $commodity->id,
                'user_id' => 80000,
                'warehouse_id' => 1
            ])
            ->orderByDesc("id")
            ->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals(10, $log[0]["total_quantity"]);

        //验证小包产品还是有占用到储位
        $containers = WarehousesStorage::query()
            ->where([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1
            ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        // 验证是否创建了箱子
        // 进行一些验证
        // 查看箱子数据是否正常写入
        $containers[0]->refresh();
        $box = StorageBox::query()->where('container_id', $containers[0]->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $containers[0]->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehousesStorageCommoditys[0]->commodity_id);
        $this->assertEquals($box->id, $warehousesStorageCommoditys[0]->box_id);
        $this->assertEquals('commodity', $box->data_type);

        //验证上架时间转移
        Assert::assertEquals($warehousesStorageCommoditys[0]->put_on_at, $bulkStorageBoxItems[0]->put_on_at);

        // 验证是否正常扣费了
        $chargeDetails = $bulkCommodity->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $exits = collect($chargeDetails)->filter(function ($chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == 'CHARGE_NAME_CHANGE_BARCODE') {
                return true;
            }
        });
        $this->assertEquals(1, $exits->count());

        // 因为大宗的批次上架时间为 2008-08-08 08:08:08，而储位的最老批次时间为：now()
        // 所以这里断言，储位的最老批次时间应该更新为   2008-08-08 08:08:08
        $storage->refresh();
        $this->assertEquals('2008-08-08 08:08:08', $storage->take_batch_time);

        //验证大宗产品出入库日志下架总数
        $bulkLog = BulkWarehouseInventoryLog::query()->
            where([
                'commodity_id' => $bulkCommodity->id,
                'user_id' => 80000,
                'warehouse_id' => 1,
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE
            ])
            ->orderByDesc("id")
            ->get();

        Assert::assertEquals(1, $bulkLog->count());
        Assert::assertEquals(90, $bulkLog[0]["total_quantity"]);
        Assert::assertEquals(10, $bulkLog[0]["deduce_quantity"]);
        Assert::assertEquals(100, $bulkLog[0]["before_quantity"]);
        Assert::assertEquals(90, $bulkLog[0]["after_quantity"]);
    }


    /**
     * 测试大转小时，小包产品不存在，则会创建一个新的小包产品
     */
    public function testBulkCommodityToCommodityiWhileCommodityNotExist()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000,
            ])->id
        ]);
        $bulkStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'source' => 'bulk_warehouse_entry',
            'type' => 'box',
            'is_transport' => false,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkStorage->id,
            'tracking_no' => 'zxczxczxc',
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_type' => BulkCommodity::class,
            'commodity_id' => $bulkCommodity->id,
            'count' => 100,
            'box_id' => $box->id,
            'mounted_count' => 100,
            'put_on_at' => '2008-08-08 08:08:08',
        ]);

        $url = route('bulk.commodities.change-type', [
            'id' => $bulkCommodity->id,
        ]);
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
            'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        $response->assertOk();
        $this->assertTrue(Commodity::where('user_id', 80000)->where('SKU', $bulkCommodity->SKU)->exists());
    }


    public function testBulkCommodityToCommodityiWhenFinishButCommodityNotExist()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
            'unique_commodity_id' => factory(UniqueCommodity::class)->create([
                'user_id' => 80000,
            ])->id
        ]);
        $bulkStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'source' => 'bulk_warehouse_entry',
            'type' => 'box',
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulkCommodity->id,
            'is_transport' => false,
        ]);
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkStorage->id,
            'tracking_no' => 'zxczxczxc',
        ]);
        $boxItem = factory(BulkStorageBoxItem::class)->create([
            'commodity_type' => BulkCommodity::class,
            'commodity_id' => $bulkCommodity->id,
            'count' => 100,
            'box_id' => $box->id,
            'mounted_count' => 100,
            'put_on_at' => '2008-08-08 08:08:08',
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $bulkStorage->container_id,
            'user_id' => 80000,
        ]);

        $bulkStorage->take_batch_id = $boxItem->id;
        $bulkStorage->take_batch_time = $boxItem->put_on_at;
        $bulkStorage->save();

        $commodityWarehouse = $bulkCommodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();

        $url = route('bulk.commodities.change-type', [
            'id' => $bulkCommodity->id,
        ]);
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
            'type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        $response->assertOk();
        $taskId = $response->json('data.id');

         // 查找一个流通区储位
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 假设储位有了最老批次，主要为了后面验证，大转小过来，会更新到储位的最老批次
        $storage->take_batch_id = 1;
        $storage->take_batch_time = now();
        $storage->save();

        // 开始执行任务，拿取推荐储位数据
        $url = route('admin.storage-task.start', [
            'id' => $taskId
        ]);
        $response = $this->adminSignIn()->post($url);
        $response->assertOk();


        // 把小包产品删除掉，模拟如果此时小包商品不存在，应当抛出异常
        Commodity::where('user_id', 80000)->where('SKU', $bulkCommodity->SKU)->delete();
        $url = route('admin.storage-task.finish-bulk-commodity', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->post($url, [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => '30',
                ]
            ]
        ]);
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "SKU为{$bulkCommodity->SKU}的小包产品不存在，无法转换");
    }
    /**
     * 大转小上架异常释放排他锁
     * @group test-bulk-commodity-to-commodity-fail
     * @return void
     */
    public function testBulkCommodityToCommodityException()
    {
        // 整理出来一个大宗的商品
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000
        ]);
        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'commodity_id' => $bulkCommodity->id,
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
        ]);
        // 已被占用的储位
        $storage = factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => 111,
        ]);

        $this->adminSignIn()->post(route('admin.storage-task.finish-bulk-commodity', [
            'id' => $task->id,
        ]), [
            'shelves_data' => [
                [
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 100,
                    'maxcount' => '300',
                ]
            ]
        ])->assertStatus(422);
        // 没有未释放的排他锁
        $this->assertEquals(0, WarehouseStoragePutawayHoldLog::whereNull('released_at')->count());
    }
}
