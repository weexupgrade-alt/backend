<?php

namespace Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CanTransferListTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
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
    }

    /**
     * 测试可补货列表的filter筛选
     * @test
     * @group test-warehouse-task-controller-can-transfer-list-ok
     * @return void
     */
    public function testCanTransferList()
    {
        //  整理下数据，首先是商品，3个商品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 然后就是区别出来，
        // 首先商品1，是处于可补货状态
        // 商品2，补货草稿状态
        // 商品3，补货中状态
        // 三个商品都是流通区不满, 密集区有很多货
        foreach ([$commodity1, $commodity2, $commodity3] as $commodity) {
            $storageRack = WarehouseStorage::query()
                ->whereNull('commodity_id')
                ->where('warehouse_id', 1)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->first();
            $storageRack->commodity_id = $commodity->id;
            $storageRack->maxcount = 10;
            $storageRack->is_full = false;
            $storageRack->save();

            $boxRack = factory(WarehouseStorageBox::class)->create([
                'container_id' => $storageRack->id,
            ]);
            // 流通区创建一个批次数据
            factory(WarehouseStorageBoxCommodity::class)->create([
                'container_id' => $storageRack->container_id,
                'count' => 10,
                'warehouse_id' => 1,
                'mounted_count' => 1,
                'commodity_id' => $commodity->id,
                'user_id' => 80000,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $boxRack->id,
            ]);

            // 查看是否能拿到商品剩余数量
            $storageRack->fresh();
            $this->assertEquals(1, $storageRack->total_mounted_count);

            // 在给这个商品做个密集区
            $storageStack = WarehouseStorage::query()
                ->whereNull('commodity_id')
                ->where('warehouse_id', 1)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->first();
            $storageStack->commodity_id = $commodity->id;
            $storageStack->maxcount = 100;
            $storageStack->save();

            $boxStack = factory(WarehouseStorageBox::class)->create([
                'container_id' => $storageStack->id,
            ]);
            // 密集区配套个批次数据
            $batch = factory(WarehouseStorageBoxCommodity::class)->create([
                'container_id' => $storageStack->container_id,
                'count' => 100,
                'warehouse_id' => 1,
                'mounted_count' => 100,
                'commodity_id' => $commodity->id,
                'user_id' => 80000,
                'storage_area' => Warehouse::AREA_STACK,
                'box_id' => $boxStack->id,
            ]);

            $storageStack->take_batch_id = $batch->id;
            $storageStack->take_batch_time = $batch->put_on_at;
            $storageStack->save();

            // 看下密集区剩余数量
            $storageStack->fresh();
            $this->assertEquals(100, $storageStack->total_mounted_count);
        }

        // 基础数据 先这样，试下筛选看看情况
        $url = route('admin.storage-task.can-transfer-list');
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 应该3单都查出来了
        $this->assertEquals(3, $content['data']['total']);

        // 这时候 2商品 3商品生成任务，然后加上筛选条件试试
        factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
            'commodity_id' => $commodity2->id,
            'status' => WarehouseStorageTask::STATUS_DRAFT,
        ]);
        $model = factory(WarehouseStorageTask::class)->create([
            'source_type' => WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
            'commodity_id' => $commodity3->id,
            'status' => WarehouseStorageTask::STATUS_STARTING,
        ]);
        $model->status = WarehouseStorageTask::STATUS_STARTING;
        $model->save();

        // 在来一个正常查询，应该还是3单
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        $this->assertEquals(3, $content['data']['total']);

        // 接下来带查询条件
        $requestData = [
            'status' => 'zxczxczx'
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);

        $this->assertEquals('状态必须是 draft, starting, unstart 之一', $content['message']);

        // 正常传个状态
        $requestData['status'] = 'unstart';
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 应该查出来一个单
        $this->assertEquals(1, $content['data']['total']);
        // transfer_status 应该是空的
        $this->assertEmpty($content['data']['data'][0]['transfer_status']);
        // 验证下商品id
        $this->assertEquals($commodity1->id, $content['data']['data'][0]['commodity']['id']);

        // ok 继续换个状态查询
        $requestData['status'] = WarehouseStorageTask::STATUS_DRAFT;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 应该把 商品2 查出来了
        $this->assertEquals(1, $content['data']['total']);
        // transfer_status 应该是草稿
        $this->assertEquals(WarehouseStorageTask::STATUS_DRAFT, $content['data']['data'][0]['transfer_status']);
        // 验证下商品id
        $this->assertEquals($commodity2->id, $content['data']['data'][0]['commodity']['id']);

        // 在换个状态查询
        $requestData['status'] = WarehouseStorageTask::STATUS_STARTING;
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 应该把 商品3 查出来了
        $this->assertEquals(1, $content['data']['total']);
        // transfer_status 应该是进行中
        $this->assertEquals(WarehouseStorageTask::STATUS_STARTING, $content['data']['data'][0]['transfer_status']);
        // 验证下商品id
        $this->assertEquals($commodity3->id, $content['data']['data'][0]['commodity']['id']);
    }
}
