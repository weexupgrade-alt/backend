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
            ],[
                'id' => 2,
                'container_id' => 2,
                'tracking_no' => 'tracking_no_2',
                'boxId' => 'boxId_2',
                'created_at' => now(),
                'updated_at' => now(),
                'deleted_at' => now(),
            ],[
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
        $this->artisan('ones:commodity-storage-merge:merge:merge-storage-boxes')->assertSuccessful();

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
    }
}
