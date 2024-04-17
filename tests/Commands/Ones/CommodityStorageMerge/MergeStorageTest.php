<?php

namespace Ones\CommodityStorageMerge;

use App\WarehousesStorage;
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
        $result = DB::table('temp_warehouses_storages')->get();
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

        // 检查数据
        $this->artisan(StorageIdConflictTest::$commandConflictCheck2)->assertSuccessful();

        // 制造一条问题数据
        factory(WarehousesStorage::class)->create();
        $this->artisan(StorageIdConflictTest::$commandConflictCheck2)->assertFailed();
    }
}
