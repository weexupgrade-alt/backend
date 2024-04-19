<?php

namespace Scope;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;
use Tests\Unit\UnitTestCase;

class WarehouseInventoryLogDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-warehouse-inventory-log
     * @return void
     */
    public function testDataTypeScopeWarehouseInventoryLog()
    {
        DB::table('warehouse_inventory_logs')->delete();
        DB::table('v2_warehouse_inventory_logs')->delete();

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => factory(User::class)->create()->id,
        ]);
        // 往旧表中插入数据
        DB::table('warehouse_inventory_logs')->insert([
            'id' => 1,
            'warehouse_id' => 1,
            'change_method' => 'warehouse-entry',
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'before_quantity' => 0,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'container_id' => 1,
            'user_id' => 80000,
            'request_id' => 'request_id' . 1,
            'remark' => 'remark' . 1,
            'storage_area_old' => Warehouse::AREA_RACK,
            'total_quantity' => 1,
            'before_maxcount' => 1,
            'after_maxcount' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'created_at' => '2023-12-05 00:00:00',
            'updated_at' => now(),
        ]);
        // 正常查询应该是查不到的
        $result = WarehouseInventoryLog::query()->get();
        $this->assertCount(0, $result);

        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 1,
            'data_type' => 'commodity',
            'warehouse_id' => 1,
            'change_method' => 'warehouse-entry',
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'before_quantity' => 0,
            'after_quantity' => 1,
            'commodity_id' => $commodity->id,
            'container_id' => 1,
            'user_id' => 80000,
            'request_id' => 'request_id' . 1,
            'remark' => 'remark' . 1,
            'storage_area_old' => Warehouse::AREA_RACK,
            'total_quantity' => 1,
            'before_maxcount' => 1,
            'after_maxcount' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'created_at' => '2024-01-02 00:00:00',
            'updated_at' => now(),
        ]);
        // 应该是可以查询到数据的
        $result = WarehouseInventoryLog::query()->get();
        $this->assertCount(1, $result);

        // 插入一个大宗的
        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 2,
            'data_type' => 'bulk_commodity',
            'warehouse_id' => 1,
            'change_method' => 'warehouse-entry',
            'add_quantity' => 1,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $commodity2->id,
            'container_id' => 1,
            'user_id' => 80000,
            'request_id' => 'request_id' . 1,
            'remark' => 'remark' . 1,
            'storage_area_old' => Warehouse::AREA_RACK,
            'total_quantity' => 1,
            'before_maxcount' => 1,
            'after_maxcount' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'created_at' => '2024-12-05 00:00:00',
            'updated_at' => now(),
        ]);
        $result = WarehouseInventoryLog::query()->get();
        $this->assertCount(1, $result);

        // 测试 factory 创建
        factory(WarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity2->id,
            'user_id' => 1,
            'change_method' => 'warehouse-entry',
            'created_at' => '2024-01-02 00:00:00',
            'add_quantity' => 0,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 0,
        ]);
        $result = WarehouseInventoryLog::query()->get();
        $this->assertCount(2, $result);

        // 测试 model 创建
        $model = new WarehouseInventoryLog();
        $model->id = 3;
        $model->warehouse_id = 1;
        $model->change_method = 'warehouse-entry';
        $model->add_quantity = 0;
        $model->deduce_quantity = 1;
        $model->before_quantity = 1;
        $model->after_quantity = 0;
        $model->commodity_id = $commodity2->id;
        $model->container_id = 1;
        $model->user_id = 1;
        $model->request_id = 'request_id' . 1;
        $model->remark = 'remark' . 1;
        $model->storage_area_old = Warehouse::AREA_RACK;
        $model->total_quantity = 1;
        $model->before_maxcount = 1;
        $model->after_maxcount = 1;
        $model->storage_area = Warehouse::AREA_STACK;
        $model->created_at = '2024-01-02 00:00:00';
        $model->updated_at = now();
        $model->save();

        $result = WarehouseInventoryLog::query()->get();
        $this->assertCount(3, $result);
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-warehouse-inventory-log-admin-api
     * @return void
     */
    public function testAdminInventorLogsApi()
    {
        $this->testDataTypeScopeWarehouseInventoryLog();

        $baseUrl = 'admin.inventory-logs.index';
        // 使用接口进行查询
        $response = $this->adminSignIn()->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 这里查询应该是连老表一起查询了，不加查询条件应该查询出来 3条数据
        $this->assertEquals(3, $content['data']['total']);

        // 添加一些查询条件进行查询
        // 查询起止日期，查 24年的，应该只有二个
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryDateRange' => '2024-01-01 - 2024-01-03'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);

        // 查询起止日期，查 23年的，应该会把旧表的也查询出来这里会查出来一个
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryDateRange' => '2023-12-01 - 2023-12-31'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询 in  或者 out, 应该都会查询出来两个
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryType' => 'in'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        $response = $this->adminSignIn()->get(route($baseUrl, [
            'queryType' => 'out'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-warehouse-inventory-log-home-api
     * @return void
     */
    public function testHomeInventorLogsApi()
    {
        $user = User::query()->find(80000);
        $this->testDataTypeScopeWarehouseInventoryLog();

        // 使用接口进行查询
        $response = $this->signIn($user)->get(route('home.inventory-logs.index', [
            'warehouse_id' => 1
        ]));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 这里正常查询是不查老表的，应该查询出来 1条数据
        $this->assertEquals(1, $content['data']['total']);

        // 加个查询条件
        $response = $this->signIn($user)->get(route('home.inventory-logs.index', [
            'warehouse_id' => 1,
            'queryType' => 'in',
        ]));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 带条件查询 应该出来两个
        $this->assertEquals(2, $content['data']['total']);
    }
}
