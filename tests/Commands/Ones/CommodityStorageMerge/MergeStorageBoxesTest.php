<?php

namespace Ones\CommodityStorageMerge;

use App\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tests\Traits\SignIn;

class MergeStorageBoxesTest extends TestCase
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
     * @group merge-storage-boxes
     */
    public function testMergeStorageBoxes()
    {
        // 整理数据
        DB::table('bulk_storage_boxes')->insert([
            [
                'id' => 1,
                'container_id' => 1,
                'tracking_no' => 'tracking_no_1',
                'boxId' => 'boxId_1',
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => now(),
            ], [
                'id' => 2,
                'container_id' => 2,
                'tracking_no' => 'tracking_no_2',
                'boxId' => 'boxId_2',
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => now(),
            ], [
                'id' => 3,
                'container_id' => 3,
                'tracking_no' => 'tracking_no_3',
                'boxId' => 'boxId_3',
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => now(),
            ],
        ]);
        // 执行合并sql
        $this->artisan('ones:commodity-storage-merge:storage-type-update-ids')->assertSuccessful();
        // 执行合并sql
        $this->artisan('ones:commodity-storage-merge:merge:merge-storage')->assertSuccessful();

        $result = DB::table('v2_warehouses_storage_boxes')->get();
        // 查看下合并后的数量
        $this->assertCount(3, $result);
        // 查看所有的字段是否都能对的上
        $storageBoxes = DB::table('bulk_storage_boxes')->get()->toArray();
        foreach ($storageBoxes as $box) {
            $resultById = $result->keyBy('id');
            $targetStorage = $resultById[$box->id];
            foreach (collect($box)->keys() as $attribute) {
                if ($box->$attribute != $targetStorage->$attribute) {
                    $this->fail('warehouses_storages 合并后字段对应不上，old->' . $attribute . ' = ' . $box->$attribute . '；new->' . $attribute . ' = ' . $targetStorage->$attribute);
                }
            }
        }

        // 检查
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertSuccessful();
        DB::table('v2_warehouses_storage_boxes')->insert([
            'id' => 4,
            'data_type' => 'bulk_commodity',
            'container_id' => 4,
            'tracking_no' => 'tracking_no_1',
            'boxId' => 'boxId_1',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => now(),
        ]);
        $this->artisan('ones:commodity-storage-merge:id-conflict-check:merge-storage-check')->assertFailed();
    }
}
