<?php

namespace Ones\CommodityStorageMerge;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class MergeStorageBoxesItemTest extends TestCase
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
     * @group merge-storage-boxes-items
     */
    public function testMergeStorageBoxesItem()
    {
        // 整理几个需要合并的数据
        // 先是小包批次表
        for ($i = 1; $i <= 3; $i++) {
            DB::table('warehouses_storage_commodities')->insert([
                'id' => $i,
                'container_id' => $i,
                'count' => $i,
                'put_on_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
                'released_at' => now(),
                'last_paid_at' => now(),
                'next_paid_at' => now(),
                'last_executed_at' => now(),
                'source' => 'zpc',
                'source_id' => $i,
                'mounted_count' => $i,
                'commodity_id' => $i,
                'user_id' => 80000,
                'deleted_at' => now(),
                'remark' => 'zpc',
                'currency' => Warehouse::CURRENCY_USD,
                'storage_area' => Warehouse::AREA_RACK
            ]);
        }

        // 大宗储位箱子物品表
        for ($i = 4; $i <= 6; $i++) {
            DB::table('bulk_storage_boxes')->insert([
                [
                    'id' => $i,
                    'container_id' => $i,
                    'tracking_no' => 'tracking_no_' . $i,
                    'boxId' => 'boxId_' . $i,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'deleted_at' => now(),
                ]
            ]);
            DB::table('bulk_storage_box_items')->insert([
               'id' => $i,
               'commodity_type' => 'bulk_commodity',
               'commodity_id' => $i,
               'count' => $i,
               'created_at' => now(),
               'updated_at' => now(),
               'box_id' => $i,
               'mounted_count' => $i,
               'deleted_at' => now(),
               'put_on_at' => now(),
               'last_executed_at' => now(),
               'last_paid_at' => now(),
               'next_paid_at' => now(),
               'storage_batch_id' => $i,
            ]);
        }

        // 先处理冲突
        $this->artisan('ones:commodity-storage-merge:storage-type-update-ids');
        // 执行脚本
        $this->artisan('ones:commodity-storage-merge:merge:merge-storage');

        $this->assertCount(6, DB::table('v2_warehouses_storage_box_commodities')->get());

        // 验证下数据
        $result = DB::table('warehouses_storage_commodities')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouses_storage_box_commodities')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('warehouses_storage_commodities 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
        $result = DB::table('bulk_storage_box_items')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouses_storage_box_commodities')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('bulk_storage_box_items 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }

        // 检查
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertSuccessful();
        // 错误数据
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 100,
            'data_type' => 'commodity',
            'container_id' => 100,
            'count' => 100,
            'put_on_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
            'released_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'last_executed_at' => now(),
            'source' => 'zpc',
            'source_id' => 100,
            'mounted_count' => 100,
            'commodity_id' => 100,
            'user_id' => 80000,
            'deleted_at' => now(),
            'remark' => 'zpc',
            'currency' => Warehouse::CURRENCY_USD,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertFailed();

        DB::table('v2_warehouses_storage_box_commodities')->where('id', 100)->delete();
        DB::table('v2_warehouses_storage_box_commodities')->insert([
            'id' => 100,
            'data_type' => 'bulk_commodity',
            'commodity_type' => 'bulk_commodity',
            'commodity_id' => 100,
            'count' => 100,
            'created_at' => now(),
            'updated_at' => now(),
            'box_id' => 100,
            'mounted_count' => 100,
            'deleted_at' => now(),
            'put_on_at' => now(),
            'last_executed_at' => now(),
            'last_paid_at' => now(),
            'next_paid_at' => now(),
            'storage_batch_id' => 100,
        ]);
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertFailed();
    }
}
