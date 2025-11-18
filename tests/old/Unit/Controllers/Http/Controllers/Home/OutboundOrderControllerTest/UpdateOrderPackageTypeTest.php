<?php

namespace OutboundOrderControllerTest;

use App\OutboundOrder;
use App\User;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class UpdateOrderPackageTypeTest extends UnitTestCase
{
    public function testBaseUpdateOrderPackageType()
    {
        // 订单数据
        $order1 = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'package_type' => OutboundOrder::PACKAGE_TYPE_CUSTOM
        ]);

        $url = 'home.outbound-orders.update-order-package-type';
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->patch(route($url));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => 'ids 字段必须填写',
        ]);

        $response = $this->patch(route($url), [
            'ids' => $order1->id,
        ]);
        $response->assertStatus(400)
            ->assertJson(['message' => 'ids 必须是个数组']);

        $response = $this->patch(route($url), [
            'ids' => [$order1->id],
            'packageType' => null,
        ]);
        $response->assertJson([
            'message' => "订单编号：{$order1->orderId}，订单类型 {$order1->order_type} 不支持批量修改包材类型",
        ]);
        $order1->order_type = OutboundOrder::TYPE_OUTBOUND_ORDER;
        $order1->state = OutboundOrder::STATE_SORTED;
        $order1->save();

        $response = $this->patch(route($url), [
            'ids' => [$order1->id],
            'packageType' => null
        ]);
        $response->assertJson([
            'message' => "订单编号：{$order1->orderId}，非草稿状态不支持批量修改包材类型",
        ]);

        $order1->state = OutboundOrder::STATE_DRAFT;
        $order1->save();

        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_CUSTOM, $order1->package_type);

        $response = $this->patch(route($url), [
            'ids' => [$order1->id],
            'packageType' => null,
        ]);
        $response->assertOk();
        $order1->refresh();

        // 验证一下订单包材是否被修改了
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_NULL, $order1->package_type);

        // 接下来准备一批订单，批量修改一下试试
        $orders = factory(OutboundOrder::class, 10)->create([
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'package_type' => OutboundOrder::PACKAGE_TYPE_CUSTOM,
            'state' => OutboundOrder::STATE_DRAFT,
        ]);

        $ids = $orders->pluck('id')->toArray();
        $response = $this->patch(route($url), [
            'ids' => $ids,
            'packageType' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $response->assertOk();
        $orders->each(function ($order) {
            $order->refresh();
            $this->assertEquals(OutboundOrder::PACKAGE_TYPE_BUBBLE, $order->package_type);
        });
    }
}
// @codingStandardsIgnoreEnd
