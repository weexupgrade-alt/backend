<?php

namespace Ones\CommodityStorageMerge;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StorageUpdateIdsTest extends TestCase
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
     * @group storage-update-ids-test
     */
    public function testStorageUpdateIds()
    {
        // 整理数据
        StorageIdConflictTest::handleData();
        $this->artisan(StorageIdConflictTest::$commandConflict)->assertSuccessful();
        // 执行批量更新ids sql
        $this->artisan(StorageIdConflictTest::$commandUpdateIds)->assertSuccessful();

        // 查看批量更新后，有没有旧的id数据
        $idMaps = DB::table('warehouses_storage_old_ids_map')->get();

        $oldIds = $idMaps->pluck('id')->toArray();
        $this->assertCount(0, DB::table('temp_warehouses_storages')->whereIn('id', $oldIds)->get());
        $this->assertCount(0, DB::table('warehouses_storage_commodities_backlogs')->whereIn('warehouses_storages_id', $oldIds)->get());
        $this->assertCount(0, DB::table('warehouse_storage_transfer_logs')->whereIn('from_warehouses_storages_id', $oldIds)->get());
        $this->assertCount(0, DB::table('warehouse_storage_transfer_logs')->whereIn('to_warehouses_storages_id', $oldIds)->get());
        $this->assertCount(0, DB::table('warehouse_storage_task_logs')->whereIn('meta->from_container_id', $oldIds)->get());

        // 运行检查脚本
        $this->artisan(StorageIdConflictTest::$commandConflictCheck)->assertSuccessful();
        $this->expectOutputRegex('/warehouses_storage_commodities_backlogs 表，字段：warehouses_storages_id正常/');
        $this->expectOutputRegex('/warehouse_storage_transfer_logs 表，字段：from_warehouses_storages_id正常/');
        $this->expectOutputRegex('/warehouse_storage_transfer_logs 表，字段：to_warehouses_storages_id正常/');
        $this->expectOutputRegex('/warehouse_storage_task_logs 表，字段：meta->from_container_id正常/');
        $this->expectOutputRegex('/temp_warehouses_storages 表，字段：id正常/');

        // 临时插入一条冲突id的数据，看下出错的情况能否被检查出来，
        DB::table('warehouse_storage_task_logs')->insert([
            'id' => $idMaps[0]->new_id,
            'task_id' => 123,
            'meta' => json_encode(
                [
                    "from_container_id" => $idMaps[0]->id,
                ]
            )
        ]);
        $this->artisan(StorageIdConflictTest::$commandConflictCheck)->assertSuccessful();
        $this->expectOutputRegex('/警告！表：warehouse_storage_task_logs：字段：\(meta->>\'from_container_id\'\)::BIGINT；仍然存在旧的储位id：\s*数量为：1/');
    }
}
