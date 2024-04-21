<?php

namespace Ones\CommodityStorageMerge;

use App\BulkCommodityWarehouse;
use App\CommodityWarehouse;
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
        $result = DB::table('temp_bulk_commodity_warehouses')->get();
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

        // 检查数据
        $this->artisan(CommodityWarehousesConflictTest::$commandConflictCheck2)->assertSuccessful();
        // 创造一个问题数据
        $result = factory(CommodityWarehouse::class)->create();
        $this->artisan(CommodityWarehousesConflictTest::$commandConflictCheck2)->assertFailed();
        $result->delete();

        // 创造一个问题数据
        factory(BulkCommodityWarehouse::class)->create();
        $this->artisan(CommodityWarehousesConflictTest::$commandConflictCheck2)->assertFailed();
    }
}
