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

        $this->artisan('migrate');
    }

    /**
     * @group commodity-storage-merge
     * @group data-type-scope-bulk-commodity-warehouse
     * @return void
     */
    public function testDataTypeScopeBulkCommodityWarehouse()
    {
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
        factory(BulkCommodityWarehouse::class)->create();
        $result = BulkCommodityWarehouse::query()->get();
        $this->assertCount(4, $result);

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
        $this->assertCount(5, $result);

        $result = BulkCommodityWarehouse::query()->find(3);
        $this->assertEquals('bulk_commodity', $result->data_type);
    }
}
