<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use WithFaker;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 小包出库搜索 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersSearchSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
            ])
        )->assertStatus(200);
    }
    /**
     * 小包出库搜索失败 - 出库单状态不正确
     * @group OutboundOrders
     */
    public function testOutboundOrdersSearchWithWrongStateFail()
    {
        $order = factory(OutboundOrder::class)->create();
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
            ])
        )->assertStatus(422)
        ->assertSeeText('订单状态不正确，该订单状态为');
    }
    /**
     * 小包出库分批作废订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersSpreadBatchDeleteSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $this->adminSignIn()->deleteJson(
            route('admin.outbound-orders.spread-batch-delete'),
            [
                'ids' => [$order->id],
                'queryState' => OutboundOrder::STATE_DRAFT
            ]
        )->assertStatus(200);
    }


    /**
     * 小包出库查看订单 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrdersShowSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.show', ['outbound_order' => $order->id])
        )->assertStatus(200)
            ->assertSee($order->id)
            ->assertSee($address->id);
    }

    /**
     * 测试是否多单筛选
     */
    public function testOutboundOrderFilterByIsMultiOrder()
    {
        $commodity = factory(Commodity::class)->create();
        $order1Sku2Count = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order1Sku2Count['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        $order1Sku1Count = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order1Sku1Count['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $order2Sku1Count = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2Sku1Count['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2Sku1Count['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['queryIsMultiOrder' => 'true'])
        )->assertStatus(200)
            ->assertSee($order1Sku2Count->id)
            ->assertSee($order2Sku1Count->id)
            ->assertDontSee($order1Sku1Count->id);

        $this->adminSignIn()->get(
            route('admin.outbound-orders.index', ['queryIsMultiOrder' => 'false'])
        )->assertStatus(200)
            ->assertDontSee($order1Sku2Count->id)
            ->assertDontSee($order2Sku1Count->id)
            ->assertSee($order1Sku1Count->id);
    }
}
