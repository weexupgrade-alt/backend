<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseStorageTaskControllerTest;

use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\Unit\UnitTestCase;

class CreateOutboundTransferTest extends UnitTestCase
{
    public function testCreateOutboundTransferValidate()
    {
        $url = 'admin.storage-task.create-outbound-transfer';

        $response = $this->adminSignIn()->post(route($url));
        $response->assertStatus(400);
        $this->assertEquals('order id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => 'order_id',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('order id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => -1,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('order id 的最小长度为 1 位', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => 1,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('item id 字段必须填写', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => 1,
            'item_id' => 'item_id',
        ]);
        $response->assertStatus(400);
        $this->assertEquals('item id 必须是个整数', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => 1,
            'item_id' => -1,
        ]);
        $response->assertStatus(400);
        $this->assertEquals('item id 的最小长度为 1 位', $response->json('message'));

        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $storage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $item->commodity_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $response = $this->adminSignIn()->post(route($url), [
            'order_id' => $order->id,
            'item_id' => $item->id,
        ]);
        $response->assertStatus(422);
        $commodity = $item->commodity;
        $this->assertEquals("商品：{$commodity->barCode} 密集区可用库存不足（0）无法继续补货", $response->json('message'));
    }
}
