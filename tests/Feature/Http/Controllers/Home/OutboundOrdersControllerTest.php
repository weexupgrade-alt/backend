<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Tests\FeatureTestCase;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    public function testIndexSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $response = $this->signIn($order->user)->get(
            route('home.outbound-orders.index')
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 应当有 ship_to 和 items.commodity
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }


    /**
     * 测试请求校验
     */
    public function testIndexRequest()
    {
        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'exportExcel' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'queryIsMultiOrder' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('选定的 query is multi order 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'isOutOfStock' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is out of stock 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'isTransport' => 'asd'
        ]));
        $resposne->assertStatus(400);
        $content = json_decode($resposne->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine


        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }


    /**
     * queryShopName 筛选
     */
    public function testIndexWhenFilterShopName()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'shop_name' => 'abc',
        ]);
        //验证queryShopName能正常搜索
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', ['queryShopName' => $order->shop_name])
        );
        $response->assertSee($order->id)->assertStatus(200);
    }

    /**
     * 是否多单 筛选
     */
    public function testIndexWhenFilterMultiOrder()
    {
        $this->withoutExceptionHandling();
        $singleOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $singleOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $singleOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $multiOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'item_count' => 2,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $multiOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $multiOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 单单筛选
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'queryIsMultiOrder' => false,
                'warehouseId' => $singleOrder->warehouse_id,
            ])
        );
        $response->assertSee($singleOrder->id)
            ->assertDontSee($multiOrder->id);

        // 多单筛选
        $response = $this->signIn($this->user)->get(
            route('home.outbound-orders.index', [
                'queryIsMultiOrder' => 'true'
            ])
        )->assertStatus(200);

        $response->assertDontSee($singleOrder->id)
            ->assertSee($multiOrder->id);
    }

    /**
     * 正常来说，只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $response = $this->signIn($this->user)->get(route('home.outbound-orders.index'));

        $response->assertDontSee($order->orderId);
    }


    /**
     *  sku 筛选，不受只看近期三个月的控制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(3),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);

        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $response = $this->signIn($this->user)->get(route('home.outbound-orders.index', [
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee($order->orderId);
    }
}
