<?php

namespace Tests\Feature\Commodity;

use App\OutboundOrder;
use App\OrderAddress;
use Tests\Feature\ZiptoTestCase;

/**
 * Class OutboundOrderTest
 * @package Tests\Feature\Commodity
 * 小包出库测试
 */
class OutboundOrderTest extends ZiptoTestCase
{
    
    public function testScanOrderWithWrongShippingPrice()
    {
        // 关联issue https://github.com/zipto/backend-app/issues/1012
        // 扫描出库的逻辑调整成无法计算运费的就不能扫描成功

        // 创建无法计算运费的订单
        // 参考订单号 O815052301240011 客户ID 81505 
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'E-PAQ-STANDARD'
        ]);

        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);

        $response = $this->requestWithAdmin()->patchJson(route('admin.scan-order.update', [
            'id' => $order->id,
        ]), [
            'actual_height' => "15",
            'actual_length' => "20",
            'actual_weight' => "1",
            'actual_width' => "10",
            'material_id' => null,
        ]);
        $response->assertJson(['message' => '订单无法计算价格']);
    }
}
