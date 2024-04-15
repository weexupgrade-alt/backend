<?php

namespace Scope;

use App\BulkCommodityWarehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkCommodityWarehouseDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-bulk-commodity-warehouse
     * @return void
     */
    public function testDataTypeScopeBulkCommodityWarehouse()
    {
        DB::table('bulk_commodity_warehouses')->delete();
        DB::table('v2_commodity_warehouses')->delete();

        // 给原本表插下数据
        DB::table('bulk_commodity_warehouses')->insert([
            'id' => 1,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'total_mounted_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'sorting_count' => 1
        ]);
        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(0, $result);

        // 新表插入数据
        DB::table('v2_commodity_warehouses')->insert([
            'id' => 1,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'total_mounted_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'sorting_count' => 1,
            'data_type' => 'bulk_commodity',
        ]);
        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(1, $result);

        // 插入个小包的
        DB::table('v2_commodity_warehouses')->insert([
            'id' => 2,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'total_mounted_count' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'sorting_count' => 1,
            'data_type' => 'commodity',
        ]);
        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(1, $result);

        // 尝试 factory 创建
        factory(BulkCommodityWarehouse::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => 1,
        ]);
        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(2, $result);

        // model 创建
        $model = new BulkCommodityWarehouse();
        $model->id = 3;
        $model->commodity_id = 1;
        $model->warehouse_id = 1;
        $model->total_mounted_count = 1;
        $model->created_at = now();
        $model->updated_at = now();
        $model->sorting_count = 1;
        $model->save();

        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(3, $result);

        $result = BulkCommodityWarehouse::query()->find(3);
        $this->assertEquals('bulk_commodity', $result->data_type);
    }
}
