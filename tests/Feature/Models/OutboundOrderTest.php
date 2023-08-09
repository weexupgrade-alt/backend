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

        $order = OutboundOrder::query()->find($order->id);
        $order->appendShowAttribute();

        // 断言此时 $order 中对应这些值
        $orderArr = $order->toArray();
        $this->assertArrayHasKey('isUserDefinedChannelOrder', $orderArr);
        $this->assertArrayHasKey('hasScanOrderAt', $orderArr);
        $this->assertArrayHasKey('label', $orderArr);
        $this->assertArrayHasKey('trackUrl', $orderArr);
        $this->assertArrayHasKey('shipping_channel_detail', $orderArr);
        $this->assertArrayHasKey('items', $orderArr);
        $this->assertArrayNotHasKey('price_table', $orderArr);
        $this->assertArrayHasKey('totalCountByWarehouse', $orderArr['items'][0]['commodity']);
        $this->assertArrayHasKey('otherSortingCount', $orderArr['items'][0]);

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "/label-of-pdfs/hello";
        $order->appendShowAttribute();
        $this->assertEquals($order->label, $order->getLabelImageUrlAttribute());

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "abc";
        $order->appendShowAttribute();
        $this->assertEquals($order->label, route('images-to-pdf', ['image-urls' => $order->printLabelImages()]));
    }
}
