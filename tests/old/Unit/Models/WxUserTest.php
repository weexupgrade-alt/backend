<?php

namespace Tests\old\Unit\Models;

use App\WxUser;
use Tests\old\Unit\UnitTestCase;

class WxUserTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(WxUser::class)->create();
        $id = $model->id;

        $model->delete();

        $model = WxUser::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = WxUser::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
