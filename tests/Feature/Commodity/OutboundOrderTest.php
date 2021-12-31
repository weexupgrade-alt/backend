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
}
