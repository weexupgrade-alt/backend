<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseCommoditiesController;

use App\WarehouseStorage;
use Tests\old\Unit\UnitTestCase;

class UpdateContainerTest extends UnitTestCase
{
    public function testUpdateValidate()
    {
        $url = 'admin.warehouse-commodities.update-container';

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'id',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $warehouseStorage = factory(WarehouseStorage::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $warehouseStorage->id,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('maxcount 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $warehouseStorage->id,
        ]), [
            'maxcount' => 'maxcount',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('maxcount 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $warehouseStorage->id,
        ]), [
            'maxcount' => -1,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('maxcount 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $warehouseStorage->id,
        ]), [
            'maxcount' => 20,
        ]);
        $response->assertStatus(200);
        $warehouseStorage = WarehouseStorage::query()->find($warehouseStorage->id);
        $this->assertEquals(20, $warehouseStorage->maxcount);
    }
}
