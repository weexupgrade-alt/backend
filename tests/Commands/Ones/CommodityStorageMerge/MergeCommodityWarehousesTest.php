<?php

namespace Ones\CommodityStorageMerge;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class MergeCommodityWarehousesTest extends TestCase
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
     * @group merge-commodity-warehouses
     */
    public function testMergeCommodityWarehouses()
    {
        // 拿取之前的数据
        CommodityWarehousesConflictTest::handleData();

        // 开始处理冲突数据
        $this->artisan(CommodityWarehousesConflictTest::$commandConflict);

        // 到这一步，id 冲突对照表应该写好了, 直接处理原始表中的id 冲突
        $this->artisan(CommodityWarehousesConflictTest::$commandUpdateIds);

        // 开始合表
        $this->artisan(CommodityWarehousesConflictTest::$commandMerge);

        $this->assertCount(6, DB::table('v2_commodity_warehouses')->get());

        // 检查合并数据准确性
        $result = DB::table('bulk_commodity_warehouses')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_commodity_warehouses')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('bulk_commodity_warehouses 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
        $result = DB::table('commodity_warehouses')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_commodity_warehouses')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('commodity_warehouses 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
    }
}
