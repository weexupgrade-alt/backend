<?php

namespace Tests\Unit\Models;

use App\ImportTask;
use Tests\Unit\UnitTestCase;

class ImportTaskTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(ImportTask::class)->create();
        $id = $model->id;

        $model->delete();

        $model = ImportTask::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = ImportTask::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
