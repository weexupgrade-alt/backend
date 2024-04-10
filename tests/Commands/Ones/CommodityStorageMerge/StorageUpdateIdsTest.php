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

        $result = DB::table('v2_warehouses_storages')->get()->toArray();
        // 查看下合并后的数量
        $this->assertCount(6, $result);
        // 查看所有的字段是否都能对的上
        $warehouseStorages = DB::table('warehouses_storages')->get()->toArray();
        foreach ($warehouseStorages as $storage) {
            $resultById = collect($result)->keyBy('id');
            $targetStorage = $resultById[$storage->id];
            foreach (collect($storage)->keys() as $attribute) {
                if ($storage->$attribute != $targetStorage->$attribute) {
                    $this->fail('warehouses_storages 合并后字段对应不上，old->' . $attribute . ' = ' . $storage->$attribute . '；new->' . $attribute . ' = ' . $targetStorage->$attribute);
                }
            }
        }

        $bulkWarehouseStorage = DB::table('bulk_warehouse_storages')->get()->toArray();
        foreach ($bulkWarehouseStorage as $bulkStorage) {
            $resultById = collect($result)->keyBy('id');
            $targetStorage = $resultById[$bulkStorage->id];
            foreach (collect($bulkStorage)->keys() as $attribute) {
                if ($bulkStorage->$attribute != $targetStorage->$attribute) {
                    $this->fail('bulk_warehouse_storages 合并后字段对应不上，old->' . $attribute . ' = ' . $storage->$attribute . '；new->' . $attribute . ' = ' . $targetStorage->$attribute);
                }
            }
        }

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
        $this->expectOutputRegex('/警告！表：warehouse_storage_task_logs：字段：meta->from_container_id；仍然存在旧的储位id：数量为：1/');
    }
}
