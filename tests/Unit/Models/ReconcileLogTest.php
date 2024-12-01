<?php

namespace Tests\Unit\Models;

use App\ReconcileLog;
use Tests\Unit\UnitTestCase;

class ReconcileLogTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(ReconcileLog::class)->create();
        $id = $model->id;

        $model->delete();

        $model = ReconcileLog::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = ReconcileLog::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
