<?php

namespace Ones\CommodityStorageMerge;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class CommodityWarehousesConflictTest extends TestCase
{
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public static string $commandConflict = 'ones:commodity-storage-merge:id-conflict:commodity-warehouses-id-conflict';
    public static string $commandUpdateIds = 'ones:commodity-storage-merge:id-conflict:commodity-warehouses-update-ids';
    public static string $commandMerge = 'ones:commodity-storage-merge:merge:merge-commodity-warehouses';

    public function setUp(): void
    {
        parent::setUp();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $this->artisan('migrate');
    }

    public static function handleData(): void
    {
        // 整理一些冲突数据，验证脚本正确性
        for ($i = 1; $i <= 3; $i++) {
            DB::table('bulk_commodity_warehouses')->insert([
                'id' => $i,
                'commodity_id' => $i,
                'warehouse_id' => 1,
                'total_mounted_count' => $i,
                'deleted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
                'sorting_count' => $i
            ]);
            DB::table('commodity_warehouses')->insert([
                'id' => $i,
                'commodity_id' => $i,
                'warehouse_id' => 1,
                'sorting_count' => 1,
                'deleted_at' => now(),
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    /**
     * @group commodity-storage-merge
     * @group commodity-warehouses-conflict
     */
    public function testCommodityWarehouseConflict()
    {
        self::handleData();

        // 开始处理冲突数据
        $this->artisan(self::$commandConflict);

        // 查看冲突表数据
        $result = DB::table('commodity_warehouse_old_ids_map')->get();
        $this->assertCount(3, $result);
    }
}
