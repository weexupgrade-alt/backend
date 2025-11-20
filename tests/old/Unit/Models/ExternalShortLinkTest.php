<?php

namespace Tests\old\Unit\Models;

use App\Models\ExternalShortLink;
use Tests\old\Unit\UnitTestCase;

class ExternalShortLinkTest extends UnitTestCase
{
    public function testSafeDelete()
    {
        $model = factory(ExternalShortLink::class)->create();
        $id = $model->id;

        $model->delete();

        $model = ExternalShortLink::query()->find($id);

        $this->assertEmpty($model);

        // 查询出来已删除的数据
        $model = ExternalShortLink::query()->where('id', $id)->withTrashed()->first();
        $this->assertNotEmpty($model);
        $this->assertNotNull($model->deleted_at);
    }
}
