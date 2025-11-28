<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\Commodity;
use App\Models\WarehouseStorageTask;
use App\Warehouse;
use Tests\old\Unit\UnitTestCase;

class CreateCommodityTransferTest extends UnitTestCase
{
    public function testCreateCommodityTransferValidate()
    {
        $url = 'admin.storage-task.commodity-transfer-create';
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
        $this->assertEquals('storage area 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('选定的 storage area 是无效的', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('container id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('source type 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'count' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('count 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'warehouse_id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => 'asd',
            'warehouse_id' => -1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals('warehouse id 的最小长度为 1 位', $response->json('message'));

        $commodity = factory(Commodity::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 'asd',
            'source_type' => WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER,
        ]));
        $response->assertStatus(422);
        $this->assertEquals('跨区域转移需要填写数量', $response->json('message'));
    }
}
