<?php

namespace Tests\Unit\Models;

use Tests\Unit\UnitTestCase;
use App\AdminUser;

class AdminUserTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(AdminUser::class)->create();
        $id = $model->id;

        $model->delete();

        $model = AdminUser::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = AdminUser::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
