<?php

namespace Ones\CommodityStorageMerge;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CommodityWarehousesUpdateIdsTest extends TestCase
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
     * @group commodity-warehouses-update-ids
     */
    public function testCommodityWarehousesUpdateIds()
    {
        // 拿取之前的数据
        CommodityWarehousesConflictTest::handleData();

        // 开始处理冲突数据
        $this->artisan(CommodityWarehousesConflictTest::$commandConflict);

        // 处理冲突id之前 提前查询出来一会进行验证

        $ids = DB::table('bulk_commodity_warehouses')->get()->pluck('id')->toArray();

        // 到这一步，id 冲突对照表应该写好了, 直接处理原始表中的id 冲突
        $this->artisan(CommodityWarehousesConflictTest::$commandUpdateIds);
        // 到这一步 冲突id 应该已经全部解决
        $result = DB::table('bulk_commodity_warehouses')->whereIn('id', $ids)->get();
        $this->assertCount(0, $result);
    }
}
