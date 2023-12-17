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
        $commodity = factory(Commodity::class)->create();
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $response = $this->adminSignIn()->get(
            route('admin.outbound-orders.search', [
                'query1' => $order->orderId,
            ])
        );
        $response->assertOk();
        $data = $response->json();
        $this->assertEquals($data['data']['width'], $order->width);
        $this->assertEquals($data['data']['length'], $order->length);
        $this->assertEquals($data['data']['height'], $order->height);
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
     * 小包出库完成分拣 - 成功
     * @group OutboundOrders
     */
    public function testOutboundOrderFinishSortSuccess()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();


        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(200);
    }

    /**
     * 小包出库完成分拣 - fail
     * @group OutboundOrders
     */
    public function testOutboundOrderFinishSortFail()
    {
        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $response = $this->adminSignIn()->patch(
            route('admin.outbound-orders.finishSort', ['id' => $order->id])
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '该订单已完成分拣，请勿重复操作',
            'code' => 0
        ]);
    }
}
