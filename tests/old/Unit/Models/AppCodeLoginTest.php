<?php

namespace Tests\old\Unit\Models;

use App\Models\AppCodeLogin;
use Tests\old\Unit\UnitTestCase;

class AppCodeLoginTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(AppCodeLogin::class)->create();
        $id = $model->id;

        $model->delete();

        $model = AppCodeLogin::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = AppCodeLogin::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
