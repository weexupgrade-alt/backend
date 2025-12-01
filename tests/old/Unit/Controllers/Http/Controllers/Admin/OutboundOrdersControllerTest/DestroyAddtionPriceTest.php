<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class DestroyAddtionPriceTest extends UnitTestCase
{
    public function testDestroyAddtionPrice()
    {
        $url = 'admin.outbound-orders.destroy-addtion-price';
        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals("id 必须是个整数", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 参数不合法。', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("charge name 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => 'asd'
        ]);
        $response->assertStatus(400);
        $this->assertEquals("不支持的保留费用asd, 请检查", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("名称 字段必须填写", $response->json('message'));

        try {
            $response = $this->adminSignIn()->patch(route($url, [
                'id' => $order->id,
            ]), [
                'charge_name' => '运费',
                'name' => '运费',
            ]);
            print_r($response->json());
        } catch (\Throwable $th) {
            $this->assertEquals("不存在的附加费用, 无法删除", $th->getMessage());
        }
    }
}
// @codingStandardsIgnoreEnd
