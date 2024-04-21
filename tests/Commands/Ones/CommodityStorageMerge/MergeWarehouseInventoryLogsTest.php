<?php

namespace Ones\CommodityStorageMerge;

use App\Warehouse;
use App\WarehouseInventoryLog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class MergeWarehouseInventoryLogsTest extends TestCase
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
     * @group merge-warehouse-inventory-logs
     */
    public function testMergeWarehouseInventoryLogs()
    {
        // 开始整理数据
        // 大宗出入库日志
        for ($i = 1; $i <= 3; $i++) {
            DB::table('bulk_warehouse_inventory_logs')->insert([
                'id' => $i,
                'logable_type' => 'logable_type' . $i,
                'logable_id' => $i,
                'event' => 'event' . $i,
                'meta' => json_encode([$i]),
                'warehouse_id' => 1,
                'change_method' => 'change_method' . $i,
                'add_quantity' => $i,
                'deduce_quantity' => $i,
                'before_quantity' => $i,
                'after_quantity' => $i,
                'commodity_id' => $i,
                'commodity_name' => 'zxc' . $i,
                'commodity_barcode' => 'zpc' . $i,
                'container_id' => $i,
                'container' => 'container' . $i,
                'order_id' => $i,
                'order_no' => 'order_no' . $i,
                'entry_id' => $i,
                'entry_no' => 'entry_no' . $i,
                'user_id' => 80000,
                'order_type' => 'order_type' . $i,
                'request_id' => 'request_id' . $i,
                'created_at' => ($i == 3) ? '2023-12-05 00:00:00' : '2024-01-01 00:00:00',
                'updated_at' => now()
            ]);
        }

        // 小包出入库日志
        for ($i = 4; $i <= 6; $i++) {
            DB::table('warehouse_inventory_logs')->insert([
                'id' => $i,
                'warehouse_id' => 1,
                'change_method' => 'change_method' . $i,
                'add_quantity' => $i,
                'deduce_quantity' => $i,
                'before_quantity' => $i,
                'after_quantity' => $i,
                'commodity_id' => $i,
                'container_id' => $i,
                'user_id' => 80000,
                'request_id' => 'request_id' . $i,
                'remark' => 'remark' . $i,
                'storage_area_old' => Warehouse::AREA_RACK,
                'total_quantity' => $i,
                'before_maxcount' => $i,
                'after_maxcount' => $i,
                'storage_area' => Warehouse::AREA_STACK,
                'created_at' => ($i == 6) ? '2023-12-05 00:00:00' : '2024-01-01 00:00:00',
                'updated_at' => now()
            ]);
        }

        // 处理冲突在合并
        $this->artisan('ones:commodity-storage-merge:storage-type-update-ids');
        // 开始进行合并
        $this->artisan('ones:commodity-storage-merge:merge:merge-storage');

        // 有两个不是 24年的应该没合并进来，最终合并项应该有4个
        $this->assertCount(4, DB::table('v2_warehouse_inventory_logs')->get());

        // 检查下数据的一致性
        $result = DB::table('warehouse_inventory_logs')->where('created_at', '>=', '2024-01-01 00:00:00')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouse_inventory_logs')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('warehouse_inventory_logs 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
        $result = DB::table('bulk_warehouse_inventory_logs')->where('created_at', '>=', '2024-01-01 00:00:00')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouse_inventory_logs')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('bulk_warehouse_inventory_logs 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }

        // 检查数据
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertSuccessful();

        // 制造一条问题数据
        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 100,
            'warehouse_id' => 1,
            'data_type' => 'commodity',
            'change_method' => 'change_method' . 100,
            'add_quantity' => 100,
            'deduce_quantity' => 100,
            'before_quantity' => 100,
            'after_quantity' => 100,
            'commodity_id' => 100,
            'container_id' => 100,
            'user_id' => 80000,
            'request_id' => 'request_id' . 100,
            'remark' => 'remark' . 100,
            'storage_area_old' => Warehouse::AREA_RACK,
            'total_quantity' => 100,
            'before_maxcount' => 100,
            'after_maxcount' => 100,
            'storage_area' => Warehouse::AREA_STACK,
            'created_at' => '2024-01-01 00:00:00',
            'updated_at' => now()
        ]);
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertFailed();
        DB::table('v2_warehouse_inventory_logs')->where('id', 100)->delete();

        DB::table('v2_warehouse_inventory_logs')->insert([
            'id' => 100,
            'data_type' => 'bulk_commodity',
            'logable_type' => 'logable_type' . 100,
            'logable_id' => 100,
            'event' => 'event' . 100,
            'meta' => json_encode([100]),
            'warehouse_id' => 1,
            'change_method' => 'change_method' . 100,
            'add_quantity' => 100,
            'deduce_quantity' => 100,
            'before_quantity' => 100,
            'after_quantity' => 100,
            'commodity_id' => 100,
            'commodity_name' => 'zxc' . 100,
            'commodity_barcode' => 'zpc' . 100,
            'container_id' => 100,
            'container' => 'container' . 100,
            'order_id' => 100,
            'order_no' => 'order_no' . 100,
            'entry_id' => 100,
            'entry_no' => 'entry_no' . 100,
            'user_id' => 80000,
            'order_type' => 'order_type' . 100,
            'request_id' => 'request_id' . 100,
            'created_at' => '2024-01-01 00:00:00',
            'updated_at' => now()
        ]);
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertFailed();
    }
}
