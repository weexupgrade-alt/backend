<?php

namespace Tests\old\Unit\Models;

use App\ProfitRecord;
use Tests\old\Unit\UnitTestCase;

class ProfitRecordTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(ProfitRecord::class)->create();
        $id = $model->id;

        $model->delete();

        $model = ProfitRecord::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = ProfitRecord::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
