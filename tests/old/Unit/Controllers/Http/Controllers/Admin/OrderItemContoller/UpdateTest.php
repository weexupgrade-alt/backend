<?php

namespace OrderItemContoller;

use App\OrderItem;
use Tests\old\Unit\UnitTestCase;

class UpdateTest extends UnitTestCase
{
    public function testUpdate()
    {
        $url = 'admin.order-items.update';

        $response = $this->adminSignIn()->patchJson(route($url, [
            'order_item' => 'asd',
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 必须是个整数']);

        $response = $this->adminSignIn()->patchJson(route($url, [
            'order_item' => -123,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 参数不合法。']);

        $item = factory(OrderItem::class)->create([
            'meta' => [
                'zpc' => '123',
            ],
        ]);
        $response = $this->adminSignIn()->patchJson(route($url, [
            'order_item' => $item->id,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'meta 字段必须填写']);

        $response = $this->adminSignIn()->patchJson(route($url, [
            'order_item' => $item->id,
        ]), [
            'meta' => '123',
        ]);
        $response->assertStatus(400);
        $response->assertJson(['message' => 'meta 必须是个数组']);

        $response = $this->adminSignIn()->patchJson(route($url, [
            'order_item' => $item->id,
        ]), [
            'meta' => [
                'test' => '123',
            ],
        ]);
        $response->assertOk();
    }
}
