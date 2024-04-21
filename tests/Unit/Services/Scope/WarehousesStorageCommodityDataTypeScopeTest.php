<?php

namespace Scope;

use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WarehousesStorageCommodityDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-warehouse-storage-commodity
     * @return void
     */
    public function testDataTypeScopeWarehouseStorageCommodity()
    {
        DB::table('warehouses_storage_commodities')->delete();
        DB::table('v2_warehouses_storage_box_commodities')->delete();
        // 原本表
        DB::table('warehouses_storage_commodities')->insert([
            'id' => 1,
            'container_id' => 1,
            'count' => 1,
            'put_on_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
            'released_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'last_executed_at' => now(),
            'source' => 'zpc',
            'source_id' => 1,
            'mounted_count' => 1,
            'commodity_id' => 1,
            'user_id' => 80000,
            'remark' => 'zpc',
            'currency' => Warehouse::CURRENCY_USD,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        $result = WarehousesStorageCommodity::query()->get();
        $this->assertCount(0, $result);

        // 插入新表
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 1,
            'container_id' => 1,
            'data_type' => 'commodity',
            'count' => 1,
            'put_on_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
            'released_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'last_executed_at' => now(),
            'source' => 'zpc',
            'source_id' => 1,
            'mounted_count' => 1,
            'commodity_id' => 1,
            'user_id' => 80000,
            'remark' => 'zpc',
            'currency' => Warehouse::CURRENCY_USD,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        $result = WarehousesStorageCommodity::query()->get();
        $this->assertCount(1, $result);

        // 插一个大宗的
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 2,
            'container_id' => 2,
            'data_type' => 'bulk_commodity',
            'count' => 2,
            'put_on_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
            'released_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'last_executed_at' => now(),
            'source' => 'zpc',
            'source_id' => 2,
            'mounted_count' => 2,
            'commodity_id' => 2,
            'user_id' => 80000,
            'remark' => 'zpc',
            'currency' => Warehouse::CURRENCY_USD,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        $result = WarehousesStorageCommodity::query()->get();
        $this->assertCount(1, $result);

        $storage = factory(WarehousesStorage::class)->create([
            'maxcount' => 30,
            'container_id' => 3,
        ]);
        // 尝试 factory 创建
        factory(WarehousesStorageCommodity::class)->create([
            'commodity_id' => 3,
            'mounted_count' => 3,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
        ]);
        $result = WarehousesStorageCommodity::query()->get();
        $this->assertCount(2, $result);

        $model = new WarehousesStorageCommodity();
        $model->id = 3;
        $model->container_id = $storage->container_id;
        $model->count = 1;
        $model->put_on_at = now();
        $model->created_at = now();
        $model->updated_at = now();
        $model->released_at = now();
        $model->last_paid_at = now();
        $model->next_paid_at = now();
        $model->last_executed_at = now();
        $model->source = 'zpc';
        $model->source_id = 1;
        $model->mounted_count = 1;
        $model->commodity_id = 1;
        $model->user_id = 80000;
        $model->remark = 'zpc';
        $model->currency = Warehouse::CURRENCY_USD;
        $model->storage_area = $storage->storage_area;
        $model->warehouse_id = $storage->warehouse_id;
        $model->save();

        $result = WarehousesStorageCommodity::query()->get();
        $this->assertCount(3, $result);

        $result = WarehousesStorageCommodity::query()->find(3);
        $this->assertEquals('commodity', $result->data_type);
    }
}
