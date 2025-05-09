<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Commodity;
use Tests\Unit\UnitTestCase;

class CreateScatterdDeduceTest extends UnitTestCase
{
    public function testCreateScatterdDeduceValidate()
    {
        $url = 'admin.storage-task.create-scatterd-deduce';

        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('commodity id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 1,
            'warehouse_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'count' => 1,
            'warehouse_id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));

        $commodity = factory(Commodity::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]));
        $response->assertStatus(422);
        $this->assertEquals("商品：{$commodity->barCode} 可用库存不足（0）", $response->json('message'));
    }
}
