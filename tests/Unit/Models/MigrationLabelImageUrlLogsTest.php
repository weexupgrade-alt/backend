<?php

namespace Tests\Unit\Models;

use App\Models\MigrationLabelImageUrlLogs;
use Tests\Unit\UnitTestCase;

class MigrationLabelImageUrlLogsTest extends UnitTestCase
{
    /**
     * 测试模型数据插入
     * @group model-save
     * @group clear-label-oss
     * @return void
     */
    public function testSaveDataSuccess()
    {
        $model = new MigrationLabelImageUrlLogs();
        $model->object_id = 1;
        $model->order_id = 2;
        $model->box_id = 3;
        $model->type = 'order';
        $model->old_label_image_url = 'asdasdasd';
        $model->new_label_image_url = 'zxczxc';
        $model->save();

        $model = MigrationLabelImageUrlLogs::query()->first();
        $this->assertTrue(!empty($model));
    }

    /**
     * 测试批量数据插入
     * @group model-save
     * @group clear-label-oss
     * @return void
     */
    public function testBatchInsertDataSuccess()
    {
        $labelUrl = 'asdasdasd';
        $deleteOssPath = 'zxczxczxc';
        $insertData = [];

        $insertData[] = [
            'object_id' => 1,
            'order_id' => 2,
            'box_id' => null,
            'type' => 'order',
            'old_label_image_url' => $labelUrl,
            'new_label_image_url' => $deleteOssPath,
        ];
        $insertData[] = [
            'object_id' => 1,
            'order_id' => null,
            'box_id' => null,
            'type' => 'backend_task',
            'old_label_image_url' => $labelUrl,
            'new_label_image_url' => $deleteOssPath,
        ];
        $insertData[] = [
            'object_id' => 1,
            'order_id' => 2,
            'box_id' => 3,
            'type' => 'box',
            'old_label_image_url' => $labelUrl,
            'new_label_image_url' => $deleteOssPath,
        ];

        MigrationLabelImageUrlLogs::insert($insertData);

        $models = MigrationLabelImageUrlLogs::query()->get();
        $this->assertCount(3, $models);
    }
}
