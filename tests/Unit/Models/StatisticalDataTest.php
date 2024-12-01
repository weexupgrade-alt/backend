<?php

namespace Tests\Unit\Models;

use App\StatisticalData;
use Tests\Unit\UnitTestCase;

class StatisticalDataTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(StatisticalData::class)->create();
        $id = $model->id;

        $model->delete();

        $model = StatisticalData::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = StatisticalData::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
