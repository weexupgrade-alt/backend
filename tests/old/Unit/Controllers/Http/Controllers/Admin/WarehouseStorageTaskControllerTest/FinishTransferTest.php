<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Models\WarehouseStorageTask;
use Tests\old\Unit\UnitTestCase;

class FinishTransferTest extends UnitTestCase
{
    public function testFinishTransferValidate()
    {
        $url = 'admin.storage-task.commodity-transfer-finish';
        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('container id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('storage area 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 storage area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 order area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'stack',
            'warehouse_id' => 'asd',
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
            'container_id' => 'asd',
            'storage_area' => 'rack',
            'order_area' => 'stack',
            'warehouse_id' => -1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));
    }
}
