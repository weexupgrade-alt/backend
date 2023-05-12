<?php

namespace Tests\Feature\Models;

use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class OutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * 测试 appendShowAttribute 方法
     */
    public function testOutboundOrderAppendShowAttribute()
    {
        $this->mockUserPanel([]);
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id
        ]);

        $order->appendShowAttribute();

        // 断言此时 $order 中对应这些值
        $order = $order->toArray();
        $this->assertArrayHasKey('isUserDefinedChannelOrder', $order);
        $this->assertArrayHasKey('hasScanOrderAt', $order);
        $this->assertArrayHasKey('imageUrls', $order);
        $this->assertArrayHasKey('trackUrl', $order);
        $this->assertArrayHasKey('shipping_channel_detail', $order);
        $this->assertArrayHasKey('items', $order);
        $this->assertArrayNotHasKey('price_table', $order);
        $this->assertArrayHasKey('totalCountByWarehouse', $order['items'][0]['commodity']);
        $this->assertArrayHasKey('otherSortingCount', $order['items'][0]);
    }
}
