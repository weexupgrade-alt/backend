<?php

namespace Scope;

use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WarehouseStorageDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-warehouse-storage
     * @return void
     */
    public function testDataTypeScopeWarehouseStorage()
    {
        DB::table('warehouses_storages')->delete();
        DB::table('v2_warehouses_storages')->delete();

        // 给原本表插入数据试下查询
        DB::table('warehouses_storages')->insert([
            'id' => 1,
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
        $result = WarehousesStorage::query()->get();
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

        $result = WarehousesStorage::query()->get();
        $this->assertCount(1, $result);

        // 插入一个类型是大宗的， 看下是否会查询的到
        DB::table('v2_warehouses_storages')->insert([
            'id' => 2,
            'data_type' => 'bulk_commodity',
            'container_id' => 'a',
            'user_id' => null,
            'type' => 'transport_truck',
            'warehouse_id' => 1,
            'source' => 'from_commodity',
            'numeric_container_id' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // ok 查询不到是正常的
        $result = WarehousesStorage::query()->get();
        $this->assertCount(1, $result);

        // 测试 factory 文件
        factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $result = WarehousesStorage::query()->get();
        $this->assertCount(2, $result);

        // 尝试带where条件的查询
        $result = WarehousesStorage::query()->where([
            'storage_area' => Warehouse::AREA_STACK
        ])->get();
        $this->assertCount(1, $result);

        $model = new WarehousesStorage();
        $model->id = 3;
        $model->container_id = 1;
        $model->commodity_id = 1;
        $model->release_at = now();
        $model->warehouse_id = 1;
        $model->created_at = now();
        $model->updated_at = now();
        $model->storage_area = Warehouse::AREA_RACK;
        $model->maxcount = 10;
        $model->is_full = false;
        $model->lock_count = 1;
        $model->take_batch_id = 111;
        $model->take_batch_time = now();
        $model->save();

        $result = WarehousesStorage::query()->get();
        $this->assertCount(3, $result);

        $result = WarehousesStorage::query()->find(3);
        $this->assertEquals('commodity', $result->data_type);
    }
}
