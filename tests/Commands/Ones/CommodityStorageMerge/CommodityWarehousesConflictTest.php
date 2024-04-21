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
    public static string $commandUpdateIds = 'ones:commodity-storage-merge:storage-type-update-ids';
    public static string $commandMerge = 'ones:commodity-storage-merge:merge:merge-storage';
    public static string $commandConflictCheck2 = 'ones:commodity-storage-merge:id-conflict-check:merge-storage-check';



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
