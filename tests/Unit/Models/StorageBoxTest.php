<?php

namespace Tests\Unit\Models;

use App\BulkStorageBox;
use App\StorageBox;
use Tests\Unit\UnitTestCase;

class StorageBoxTest extends UnitTestCase
{
    /**
     * @test
     * @group big-small-merge-two
     * @group test-storage-box-model
     */
    public function testStorageBox()
    {
        // 主要检测一下 factory 创建是否正常， 以及查询的时候是否会自动过滤
        $model = factory(StorageBox::class)->create();

        // 默认创建没问题
        $this->assertNotNull($model);

        // 数据写一些看一下
        $model = factory(StorageBox::class)->create([
            'container_id' => 1,
            'tracking_no' => 'commodity_123',
        ]);
        $this->assertEquals($model->container_id, 1);
        $this->assertEquals($model->tracking_no, 'commodity_123');

        // 写入一个大宗箱子的数据，看查询的时候 是否会自动筛选
        factory(BulkStorageBox::class)->create();

        $alls = StorageBox::query()->get();
        foreach ($alls as $all) {
            $this->assertEquals($all->data_type, 'commodity');
        }
    }
}
