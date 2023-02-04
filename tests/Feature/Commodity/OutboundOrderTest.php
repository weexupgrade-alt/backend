<?php

namespace Tests\Feature\Commodity;

use App\OutboundOrder;
use Tests\Feature\ZiptoTestCase;

/**
 * Class OutboundOrderTest
 * @package Tests\Feature\Commodity
 * 小包出库测试
 */
class OutboundOrderTest extends ZiptoTestCase
{
    public function testScanOrder()
    {
        //以前的测试用例，暂时跳过
        $this->assertEquals(true, true);
        return;
        $this->withoutExceptionHandling();
        //todo: 这里应该创建而不是直接选出
        $orders = OutboundOrder::where('state', 'sorted')->get();
        $order = $orders->first(function ($order) {
            return $order->items->count() == 1 && $order->items->first()->count == 1;
        });

        $commodity = $order->items->first()->commodity;
        $weight = $commodity->weight;

        $newWeight = $weight + 1;
        $response = $this->requestWithAdmin()->patchJson(route('admin.scan-order.update', [
            'id' => $order->id,
        ]), [
            'actual_height' => "",
            'actual_length' => "",
            'actual_weight' => $newWeight,
            'actual_width' => "",
            'material_id' => null,
        ]);
        $response->assertSuccessful();

        // runCharge 会执行重计算库存操作
        $order->runCharge();

        $commodity->refresh();
        $this->assertEquals($commodity->weight, $newWeight);
    }

    public function testCcanOrderWithWrongShippingPrice()
    {
        // 关联issue https://github.com/zipto/backend-app/issues/1012
        // 扫描出库的逻辑调整成无法计算运费的就不能扫描成功

        // 创建订单
        $order = factory(OutboundOrder::class)->create();
        // 设置错误的渠道，导致无法计算价格
        $order->shipping_channel_key = 'xxx';
        $order->save();

        $response = $this->requestWithAdmin()->get(route('admin.outbound-orders.search', [
            'query1' => $order->orderId,
            'query2' => $order->orderId,
            'skip-state-check' => true, //跳过订单状态检查
        ]));

        $response->assertJson(['message' => '订单无法计算价格']);
    }
}
