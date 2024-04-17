<?php

namespace Ones\CommodityStorageMerge;

use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StorageIdConflictTest extends TestCase
{
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public static string $commandConflict = 'ones:commodity-storage-merge:id-conflict:storage-id-conflict';
    public static string $commandConflictCheck = 'ones:commodity-storage-merge:id-conflict-check:storage-id-conflict-check';
    public static string $commandConflictCheck2 = 'ones:commodity-storage-merge:id-conflict-check:merge-storage-check';
    public static string $commandUpdateIds = 'ones:commodity-storage-merge:storage-type-update-ids';
    public static string $commandMerge = 'ones:commodity-storage-merge:merge:merge-storage';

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

    public static function handleData()
    {
        DB::table('warehouses_storages')->insert([
            [
                'id' => 1,
                'container_id' => 1,
                'commodity_id' => 1,
                'release_at' => now(),
                'warehouse_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'storage_area' => Warehouse::AREA_RACK,
                'maxcount' => 10,
                'is_full' => false,
                'lock_count' => 1,
                'take_batch_id' => 111,
                'take_batch_time' => now(),
            ], [
                'id' => 2,
                'container_id' => 2,
                'commodity_id' => 2,
                'release_at' => now(),
                'warehouse_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'storage_area' => Warehouse::AREA_STACK,
                'maxcount' => 10,
                'is_full' => true,
                'lock_count' => 2,
                'take_batch_id' => 222,
                'take_batch_time' => now(),
            ], [
                'id' => 3,
                'container_id' => 3,
                'commodity_id' => 3,
                'release_at' => now(),
                'warehouse_id' => 1,
                'created_at' => now(),
                'updated_at' => now(),
                'storage_area' => Warehouse::AREA_RACK,
                'maxcount' => 10,
                'is_full' => true,
                'lock_count' => 3,
                'take_batch_id' => 333,
                'take_batch_time' => now(),
            ]
        ]);
        // 人工造成小包和大宗id冲突的情况
        $conflictStorage3 = DB::table('warehouses_storages')->whereIn('id', [1, 2, 3])->get()->toArray();
        $data = [
            [
                'id' => $conflictStorage3[0]->id,
                'container_id' => 'a',
                'user_id' => null,
                'type' => 'transport_truck',
                'warehouse_id' => 1,
                'source' => 'from_commodity',
                'numeric_container_id' => $conflictStorage3[0]->id,
                'created_at' => now(),
                'updated_at' => now(),
            ], [
                'id' => $conflictStorage3[1]->id,
                'container_id' => 'b',
                'user_id' => null,
                'type' => 'transport_truck',
                'warehouse_id' => 1,
                'source' => 'from_commodity',
                'numeric_container_id' => $conflictStorage3[1]->id,
                'created_at' => now(),
                'updated_at' => now(),
            ], [
                'id' => $conflictStorage3[2]->id,
                'container_id' => 'c',
                'user_id' => null,
                'type' => 'transport_truck',
                'warehouse_id' => 1,
                'source' => 'from_commodity',
                'numeric_container_id' => $conflictStorage3[2]->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];
        // 整理大宗冲突数据
        DB::table('bulk_warehouse_storages')->insert($data);

        // 整理几个要关联修改的数据
        foreach ($conflictStorage3 as $storage) {
            // warehouses_storage_commodities_backlogs 表
            DB::table('warehouses_storage_commodities_backlogs')->insert([
                'id' => $storage->id,
                'status' => 'confirm',
                'source' => 'outbound',
                'source_id' => '540447718280138752',
                'container_id' => $storage->container_id,
                'commodity_id' => 123,
                'warehouse_id' => 1,
                'batch_id' => 1,
                'warehouses_storages_id' => $storage->id,
                'count' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'is_location_last_storage' => false,
                'put_on_at' => now(),
                'serial_number' => 1,
            ]);
            // warehouse_storage_transfer_logs 表
            DB::table('warehouse_storage_transfer_logs')->insert([
                'id' => $storage->id,
                'from_warehouses_storages_id' => $storage->id,
                'to_warehouses_storages_id' => $storage->id,
                'from_container_id' => $storage->container_id,
                'to_container_id' => $storage->container_id,
                'from_storage_area' => Warehouse::AREA_RACK,
                'to_storage_area' => Warehouse::AREA_RACK,
                'warehouse_id' => 1,
                'commodity_id' => 123,
                'count' => 1,
                'batch_id' => 123,
                'user_id' => 80000,
                'source' => 'zpc',
                'source_id' => 1,
            ]);
            // warehouse_storage_task_logs 表
            DB::table('warehouse_storage_task_logs')->insert([
                'id' => $storage->id,
                'task_id' => 123,
                'meta' => json_encode(
                    [
                        "from_container_id" => $storage->id,
                    ]
                )
            ]);
        }
    }

    /**
     * @group commodity-storage-merge
     * @group id-conflict-command-test
     */
    public function testStorageIdConflictCommand()
    {
        self::handleData();
        $this->artisan(self::$commandConflict)->assertSuccessful();
        $idMaps = DB::table('warehouses_storage_old_ids_map')->get()->toArray();
        // 应该有3个id是冲突的
        $this->assertCount(3, $idMaps);
    }
}
