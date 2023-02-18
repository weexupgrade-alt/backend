<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use App\OutboundOrder;
use App\OrderAddress;

class ScanOrderTest extends ZiptoTestCase
{
    /**
     * A basic feature test example.
     *
     * @return void
     */
    public function test_batch_charge()
    {
        $total = mt_rand(10, 100);
        $ids = [];
        for ($i = 0; $i < $total; $i++) {
            // 测试批量扣费
            $order = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]);
            // 发货地址
            $address = factory(OrderAddress::class)->create([
                'orderable_id' => $order->id
            ]);
            // 将创建的订单手动设为未扣费状态
            $order->state = OutboundOrder::STATE_UNCHARGED;
            $order->save();
            $ids[] = $order->id;
        }
        $this->assertCount($total, $ids);
        $response = $this->requestWithAdmin()->patchJson("/admin/scan-order/batch-charge", ['ids' => $ids]);
        $data = $response->decodeResponseJson();
        $this->assertEquals($total, intval($data["data"]["success"]));
    }
}
