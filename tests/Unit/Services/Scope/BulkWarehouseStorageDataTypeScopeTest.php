<?php

namespace Scope;

use App\BulkWarehouseStorage;
use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkWarehouseStorageDataTypeScopeTest extends TestCase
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
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-warehouse-storage
     * @return void
     */
    public function testDataTypeScopeBulkWarehouseStorage()
    {
        DB::table('bulk_warehouse_storages')->delete();
        DB::table('v2_warehouses_storages')->delete();

        // 给原本表插入数据，看是否能够查询的到
        DB::table('bulk_warehouse_storages')->insert([
            'id' => 2,
            'container_id' => 'a',
            'user_id' => null,
            'type' => 'type',
            'warehouse_id' => 1,
            'source' => 'from_commodity',
            'numeric_container_id' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = BulkWarehouseStorage::query()->get();
        $this->assertCount(0, $result);

        // 直接插入数据，来进行搜索看是否搜索的到
        DB::table('v2_warehouses_storages')->insert([
            'id' => 1,
            'data_type' => 'commodity',
            'container_id' => 1,
            'commodity_id' => 1,
            'release_at' => now(),
            'warehouse_id' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10,
            'is_full' => false,
            'lock_count' => 1,
            'take_batch_id' => 111,
            'take_batch_time' => now(),
        ]);

        $result = BulkWarehouseStorage::query()->get();
        $this->assertCount(0, $result);

        // 插入一个类型是大宗的， 看下是否会查询的到
        DB::table('v2_warehouses_storages')->insert([
            'id' => 2,
            'data_type' => 'bulk_commodity',
            'container_id' => 'a',
            'user_id' => null,
            'type' => 'type',
            'warehouse_id' => 1,
            'source' => 'from_commodity',
            'numeric_container_id' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = BulkWarehouseStorage::query()->get();
        $this->assertCount(1, $result);

        // 测试 factory 文件
        $storage = factory(BulkWarehouseStorage::class)->create();
        $result = BulkWarehouseStorage::query()->get();
        $this->assertCount(2, $result);

        // 尝试带where条件的查询
        $result = BulkWarehouseStorage::query()->where([
            'type' => $storage->type
        ])->get();
        $this->assertCount(1, $result);

        $model = new BulkWarehouseStorage();
        $model->id = 3;
        $model->container_id = 'a';
        $model->user_id = null;
        $model->type = 'type';
        $model->warehouse_id = 1;
        $model->source = 'from_commodity';
        $model->numeric_container_id = 2;
        $model->created_at = now();
        $model->updated_at = now();
        $model->save();

        $result = BulkWarehouseStorage::query()->get();
        $this->assertCount(3, $result);

        $result = BulkWarehouseStorage::query()->find(3);
        $this->assertEquals('bulk_commodity', $result->data_type);
    }
}
