<?php

namespace Tests\old\Unit\Models;

use App\SmsCode;
use Tests\old\Unit\UnitTestCase;

class SmsCodeTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(SmsCode::class)->create();
        $id = $model->id;

        $model->delete();

        $model = SmsCode::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = SmsCode::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
