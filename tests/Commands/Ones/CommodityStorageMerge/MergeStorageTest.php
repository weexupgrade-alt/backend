<?php

namespace Ones\CommodityStorageMerge;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class MergeStorageTest extends TestCase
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
     * @group merge-storage-test
     */
    public function testMergeStorage()
    {
        // 整理数据
        StorageIdConflictTest::handleData();
        $this->artisan(StorageIdConflictTest::$commandConflict)->assertSuccessful();
        // 执行批量更新ids sql
        $this->artisan(StorageIdConflictTest::$commandUpdateIds)->assertSuccessful();
        // 执行表合并脚本
        $this->artisan(StorageIdConflictTest::$commandMerge)->assertSuccessful();

        // 查询合并数据
        $this->assertCount(6, DB::table('v2_warehouses_storages')->get());

        // 验证下数据
        $result = DB::table('warehouses_storages')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouses_storages')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('warehouses_storages 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
        $result = DB::table('bulk_warehouse_storages')->get();
        foreach ($result as $item) {
            $newTable = DB::table('v2_warehouses_storages')->where('id', $item->id)->first();
            foreach (collect($item)->keys() as $attribute) {
                if ($item->$attribute != $newTable->$attribute) {
                    $this->fail('bulk_warehouse_storages 合并后字段对应不上，old->' . $attribute . ' = ' . $item->$attribute . '；new->' . $attribute . ' = ' . $newTable->$attribute);
                }
            }
        }
    }
}
