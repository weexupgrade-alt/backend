<?php

namespace Http\Controllers\Admin\WarehouseStorageTakeController;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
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
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group test-bulk-commodity-to-commodity-ok
     * @return void
     */
    public function testBulkCommodityToCommodity()
    {
        // 开始整理数据， 好多数据需要整理，
        // 整理出来一个大宗的商品
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000
        ]);
        // 首先拿取一个大宗储位
        $bulkStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'source' => 'bulk_warehouse_entry',
            'type' => 'box'
        ]);

        // 整理出来一个储位的箱子
        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkStorage->id,
            'tracking_no' => 'zxczxczxc',
        ]);
        // 整理大宗储位箱子里面的item
        factory(BulkStorageBoxItem::class)->create([
            'commodity_type' => BulkCommodity::class,
            'commodity_id' => $bulkCommodity->id,
            'count' => 100,
            'box_id' => $box->id,
            'mounted_count' => 100,
        ]);
        // 查找一个流通区储位
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        // 创建大转小任务单
        $url = route('bulk.commodities.change-type', [
            'id' => $bulkCommodity->id,
        ]);

        $user = User::query()->find(80000);
        $response = $this->signIn($user)->patch($url, [
            'count' => 10,
        ]);
        $response->assertOk();

        // 查看任务单
        $content = json_decode($response->content(), true);
        $taskId = $content['data']['id'];

        $task = WarehouseStorageTask::query()->find($taskId);
        $this->assertEquals($bulkCommodity->id, $task->commodity_id);
        $this->assertEquals(10, $task->count);

        // 查看任务单列表
//        $url = route('home.storage-task.list');
//        $response = $this->signIn($user)->get($url . '?' . http_build_query([
//                'source_type' => 'bulk_commodity_change_type'
//            ]));
//        $response->assertOk();
//        $task->refresh();

        // 退出登陆
        auth()->logout();
        // 登陆管理员
        $this->adminSignIn();
        // 查看一下任务详情
        $url = route('admin.storage-task.show', [
            'id' => $taskId,
        ]);
        $response = $this->adminSignIn()->get($url);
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
    }
}
