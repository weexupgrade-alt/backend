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

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getUsers')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ]
            ]);
        });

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
        DB::table('bulk_warehouse_inventory_logs')->delete();
        DB::table('v2_warehouse_inventory_logs')->delete();

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => factory(User::class)->create([
                'default_warehouse' => 1,
            ])->id,
        ]);
        // 首先往旧表中插入数据
        DB::table('bulk_warehouse_inventory_logs')->insert([
            'id' => 1,
            'logable_type' => 'old_logable_type' . 1,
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
            'logable_type' => 'new_logable_type' . 1,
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
            'created_at' => '2023-12-05 00:00:00',
            'warehouse_id' => 1,
        ]);
        $result = BulkWarehouseInventoryLog::query()->get();
        $this->assertCount(2, $result);

        // 尝试 model 创建
        $model = new BulkWarehouseInventoryLog();
        $model->id = 3;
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
        // 不带查询条件是不查旧表的，应该查出来3条
        $this->assertEquals(3, $content['data']['total']);

        // 添加一些查询条件进行查询
        // 查询起止日期，查 24年的
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryDateRange' => '2024-01-01 - 2024-01-03'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(0, $content['data']['total']);

        // 查询起止日期，查 23年的
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryDateRange' => '2023-12-01 - 2023-12-31'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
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
        // 直接查询应该是 不带 23年的
        $this->assertEquals(1, $content['data']['total']);

        // 查询起止日期，查 23年的
        $response = $this->signIn($user)->get(route($baseUrl, [
            'queryDateRange' => '2023-12-01 - 2023-12-31'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
