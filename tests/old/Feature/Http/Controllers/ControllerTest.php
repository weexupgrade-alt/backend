<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\Controller;
use App\PackingMaterial;
use Tests\old\FeatureTestCase;

class ControllerTest extends FeatureTestCase
{
    /**
     * 自定义分页方法 explain 小于 指定值
     * @test
     * @group Feature\Http
     */
    public function testLessSuccess()
    {
        PackingMaterial::query()->truncate();
        \factory(PackingMaterial::class, 10)->create();

        $queryBuilder = PackingMaterial::query()->orderBy('id', 'desc');
        $controller = new Controller();
        $res = $controller->paginate($queryBuilder, 1, 20);

        $this->assertEquals(10, $res->toArray()['total']);
    }
}
