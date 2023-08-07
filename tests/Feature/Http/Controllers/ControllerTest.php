<?php

namespace Tests\Feature\Http\Controllers;

use App\Http\Controllers\Controller;
use App\PackingMaterial;
use Tests\FeatureTestCase;

class ControllerTest extends FeatureTestCase
{
    /**
     * 自定义分页方法 explain 大于 指定值
     * @test
     * @group Feature\Http
     */
    public function testGreaterSuccess()
    {
        \factory(PackingMaterial::class, 15)->create();

        $queryBuilder = PackingMaterial::query()->orderBy('id', 'desc');
        $controller = new Controller();
        $controller->compareNum = 10;
        $res = $controller->paginate($queryBuilder, 1, 10);
        $res = $res->toArray();
        $this->assertNotEquals(10, $res['total']);
        $this->assertEquals(10, count($res['data']));

        $queryBuilder = PackingMaterial::query()->orderBy('id', 'desc');
        $res = $controller->paginate($queryBuilder, 2, 10);
        $res = $res->toArray();
        $this->assertEquals(5, count($res['data']));
    }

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
