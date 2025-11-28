<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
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
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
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

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['warehouseId' => $order->warehouse_id])
        );

        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
    }

    /**
     * 请求参数校验
     */
    public function testIndexRequest()
    {
        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'exportExcel' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']); // @codingStandardsIgnoreLine

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'isTransport' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('is transport 必须是数字', $content['message']); // @codingStandardsIgnoreLine

        // 验证时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
                'queryDateRange' => $key
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $response->assertOk();
    }

    /**
     * 是否多单筛选
     */
    public function testIndexWhenFilterMultiOrder()
    {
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

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'queryIsMultiOrder' => false,
                'warehouseId' => $singleOrder->warehouse_id,
            ])
        );
        $response->assertSee((string)$singleOrder->id)
            ->assertDontSee((string)$multiOrder->id);

        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.index', [
                'queryIsMultiOrder' => 'true',
                'warehouseId' => $multiOrder->warehouse_id,
            ])
        )->assertStatus(200);

        $response->assertDontSee((string)$singleOrder->id)
            ->assertSee((string)$multiOrder->id);
    }

    /**
     * host 端默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'warehouseId' => $order->warehouse_id,
        ]));

        $response->assertDontSee($order->orderId);
    }

    /**
     * sku 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $order = factory(OutboundOrder::class)->create([
            'created_at' => now()->subMonths(4),
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);

        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);

        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $response = $this->adminSignIn()->get(route('admin.outbound-orders.index', [
            'SKU' => $commodity->SKU,
            'warehouseId' => $order->warehouse_id,
        ]));

        $response->assertSee($order->orderId);
    }
}
