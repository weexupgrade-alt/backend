<?php

namespace Scope;

use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkWarehouseInventoryLogDataTypeScopeTest extends TestCase
{
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-warehouse-inventory-log
     * @return void
     */
    public function testDataTypeScopeBulkWarehouseInventoryLog()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => factory(User::class)->create()->id,
        ]);
        // 首先往旧表中插入数据
        DB::table('bulk_warehouse_inventory_logs')->insert([
            'id' => 1,
            'logable_type' => 'logable_type' . 1,
            'logable_id' => 1,
            'event' => 'bulk-commodity-storage-change',
            'meta' => json_encode([1]),
            'warehouse_id' => 1,
            'change_method' => 'change_method' . 1,
            'add_quantity' => 1,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'commodity_name' => $commodity->declareChineseName,
            'commodity_barcode' => $commodity->barCode,
            'container_id' => 1,
            'container' => 'container' . 1,
            'order_id' => 1,
            'order_no' => 'order_no' . 1,
            'entry_id' => 1,
            'entry_no' => 'entry_no' . 1,
            'user_id' => 80000,
            'order_type' => 'order_type' . 1,
            'request_id' => 'request_id' . 1,
            'created_at' => '2023-12-05 00:00:00',
            'updated_at' => now(),
        ]);
        // 正常查询应该是查不到的
        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(0, $result);

        // 往新表插入一条数据
        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 1,
            'data_type' => 'bulk_commodity',
            'logable_type' => 'logable_type' . 1,
            'logable_id' => 1,
            'event' => 'bulk-commodity-storage-change',
            'meta' => json_encode([1]),
            'warehouse_id' => 1,
            'change_method' => 'change_method' . 1,
            'add_quantity' => 1,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'commodity_name' => $commodity->declareChineseName,
            'commodity_barcode' => $commodity->barCode,
            'container_id' => 1,
            'container' => 'container' . 1,
            'order_id' => 1,
            'order_no' => 'order_no' . 1,
            'entry_id' => 1,
            'entry_no' => 'entry_no' . 1,
            'user_id' => 80000,
            'order_type' => 'order_type' . 1,
            'request_id' => 'request_id' . 1,
            'created_at' => '2023-12-05 00:00:00',
            'updated_at' => now(),
        ]);
        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(1, $result);

        // 插入一条小包的
        // 往新表插入一条数据
        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 2,
            'data_type' => 'commodity',
            'logable_type' => 'logable_type' . 1,
            'logable_id' => 1,
            'event' => 'event' . 1,
            'meta' => json_encode([1]),
            'warehouse_id' => 1,
            'change_method' => 'change_method' . 1,
            'add_quantity' => 1,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'commodity_name' => $commodity->declareChineseName,
            'commodity_barcode' => $commodity->barCode,
            'container_id' => 1,
            'container' => 'container' . 1,
            'order_id' => 1,
            'order_no' => 'order_no' . 1,
            'entry_id' => 1,
            'entry_no' => 'entry_no' . 1,
            'user_id' => 80000,
            'order_type' => 'order_type' . 1,
            'request_id' => 'request_id' . 1,
            'created_at' => '2023-12-05 00:00:00',
            'updated_at' => now(),
        ]);
        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(1, $result);

        // 测试 factory 创建
        factory(BulkWarehouseInventoryLog::class)->create([
            'user_id' => 1,
            'event' => 'bulk-commodity-storage-change',
            'commodity_id' => $commodity2->id,
        ]);
        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(2, $result);

        // 尝试 model 创建
        $model = new BulkWarehouseInventoryLog();
        $model->id = 3;
        $model->data_type = 'bulk_commodity';
        $model->logable_type = 'logable_type' . 1;
        $model->logable_id = 1;
        $model->event = 'bulk-commodity-storage-change';
        $model->meta = json_encode([1]);
        $model->warehouse_id = 1;
        $model->change_method = 'change_method' . 1;
        $model->add_quantity = 1;
        $model->deduce_quantity = 1;
        $model->before_quantity = 1;
        $model->after_quantity = 1;
        $model->commodity_id = $commodity2->id;
        $model->commodity_name = $commodity2->declareChineseName;
        $model->commodity_barcode = $commodity2->barCode;
        $model->container_id = 1;
        $model->container = 'container' . 1;
        $model->order_id = 1;
        $model->order_no = 'order_no' . 1;
        $model->entry_id = 1;
        $model->entry_no = 'entry_no' . 1;
        $model->user_id = 1;
        $model->order_type = 'order_type' . 1;
        $model->request_id = 'request_id' . 1;
        $model->created_at = '2023-12-05 00:00:00';
        $model->updated_at = now();
        $model->save();

        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(3, $result);
    }

    /**
     * 测试一下接口的查询-Admin
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-warehouse-inventory-log-admin-api
     * @return void
     */
    public function testAdminBulkInventorLogsApi()
    {
        $this->testDataTypeScopeBulkWarehouseInventoryLog();

        $baseUrl = 'admin.bulk-commodities.storage-records';
        $response = $this->adminSignIn()->get(route($baseUrl));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 应该是把旧表的也查出来了，应该查出来了 4条数据
        $this->assertEquals(4, $content['data']['total']);
    }

    /**
     * 测试一下接口的查询-Home
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-warehouse-inventory-log-home-api
     * @return void
     */
    public function testHomeBulkInventorLogsApi()
    {
        $user = User::query()->find(80000);
        $this->testDataTypeScopeBulkWarehouseInventoryLog();

        $baseUrl = 'bulk.commodities.storage-records';
        $response = $this->signIn($user)->get(route($baseUrl));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 应该是把旧表的也查出来了，应该查出来了 2条数据
        $this->assertEquals(2, $content['data']['total']);
    }
}
