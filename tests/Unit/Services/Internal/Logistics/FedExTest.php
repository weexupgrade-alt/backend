<?php

namespace Tests\Unit\Services\Internal\Logistics;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Tests\UnitTestCase;

class FedExTest extends UnitTestCase
{
    public function testWhenGetLabelRequest()
    {
        $commodity = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'user_id' => 80000,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);
        $returnOrder->items()->save($orderItem);
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);

        $api = $returnOrder->getChannelApi();

        $reflectionClass = new \ReflectionClass($api);
        $reflectionMethod = $reflectionClass->getMethod('getLabelRequest');
        $reflectionMethod->setAccessible(true); // 设置方法可访问

        // 调用 protected 方法并断言结果
        $result = $reflectionMethod->invoke($api);
        //断言数组中包含的元素
        $this->assertArrayHasKey('labelType', $result['meta']);
        $this->assertSame('RETURN_ORDER', $result['meta']['labelType']);

        $this->assertArrayHasKey('orderId', $result['meta']);
        $this->assertSame($returnOrder->getOrderId(), $result['meta']['orderId']);
    }
}