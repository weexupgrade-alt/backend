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

        $this->artisan('migrate');
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-commodity-warehouse
     * @return void
     */
    public function testDataTypeScopeCommodityWarehouse()
    {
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

        factory(CommodityWarehouse::class)->create();
        $result = CommodityWarehouse::query()->get();
        $this->assertCount(4, $result);

        $model = new CommodityWarehouse();
        $model->id = 3;
        $model->commodity_id = 1;
        $model->warehouse_id = 1;
        $model->sorting_count = 1;
        $model->created_at = now();
        $model->updated_at = now();
        $model->save();

        $result = CommodityWarehouse::query()->get();
        $this->assertCount(5, $result);

        $result = CommodityWarehouse::query()->where('id', 3)->first();
        $this->assertEquals('commodity', $result->data_type);
    }
}
