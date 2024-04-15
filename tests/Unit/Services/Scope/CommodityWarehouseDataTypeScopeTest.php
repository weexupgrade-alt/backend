<?php

namespace Scope;

use App\CommodityWarehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CommodityWarehouseDataTypeScopeTest extends TestCase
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
     * @group data-type-scope-commodity-warehouse
     * @return void
     */
    public function testDataTypeScopeCommodityWarehouse()
    {
        DB::table('commodity_warehouses')->delete();
        DB::table('v2_commodity_warehouses')->delete();

        // 旧表插入数据
        DB::table('commodity_warehouses')->insert([
            'id' => 1,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'sorting_count' => 1,
            'created_at' => now(),
            'updated_at' => now()
        ]);
        $result = CommodityWarehouse::query()->get();
        $this->assertCount(0, $result);

        // 新表插入数据
        DB::table('v2_commodity_warehouses')->insert([
            'id' => 1,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'sorting_count' => 1,
            'data_type' => 'commodity',
            'created_at' => now(),
            'updated_at' => now()
        ]);
        $result = CommodityWarehouse::query()->get();
        $this->assertCount(1, $result);

        DB::table('v2_commodity_warehouses')->insert([
            'id' => 2,
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'sorting_count' => 1,
            'data_type' => 'bulk_commodity',
            'created_at' => now(),
            'updated_at' => now()
        ]);
        $result = CommodityWarehouse::query()->get();
        $this->assertCount(1, $result);

        factory(CommodityWarehouse::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => 1,
        ]);
        $result = CommodityWarehouse::query()->get();
        $this->assertCount(2, $result);

        $model = new CommodityWarehouse();
        $model->id = 3;
        $model->commodity_id = 1;
        $model->warehouse_id = 1;
        $model->sorting_count = 1;
        $model->created_at = now();
        $model->updated_at = now();
        $model->save();

        $result = CommodityWarehouse::query()->get();
        $this->assertCount(3, $result);

        $result = CommodityWarehouse::query()->where('id', 3)->first();
        $this->assertEquals('commodity', $result->data_type);
    }
}
