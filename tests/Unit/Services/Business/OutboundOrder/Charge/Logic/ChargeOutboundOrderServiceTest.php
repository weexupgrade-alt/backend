<?php

namespace Tests\Unit\Services\Business\OutboundOrder\Charge\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\Business\OutboundOrder\Charge\ChargeOutboundOrderService;
use Tests\TestCase;

class ChargeOutboundOrderServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $order = $this->createOrderForCharge([
            'state' => OutboundOrder::STATE_UNCHARGED,
        ]);

        $service = ChargeOutboundOrderService::getService('charge_outbound_order', [
            'id' => $order->id,
        ]);

        $result = $service->handle();

        $order = $order->refresh();
        $this->assertSame($order->id, $result->id);
        $this->assertSame(OutboundOrder::STATE_FINISHED, $order->state);
    }

    public function testRunWhenInvalidState()
    {
        $order = $this->createOrderForCharge([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
        ]);

        $service = ChargeOutboundOrderService::getService('charge_outbound_order', ['id' => $order->id,]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('scan-order.charge.deduction-failed', [
            'message' => Helper::trans('shipping-order.charge.invalid-state'),
        ]));

        $service->handle();
    }

    public function testRunWhenOrderNotFound()
    {
        $service = ChargeOutboundOrderService::getService('charge_outbound_order', ['id' => 9999999]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('outbound-orders.common.order-not-found'));

        $service->handle();
    }

    private function createOrderForCharge(array $overrides = []): OutboundOrder
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        foreach ($overrides as $key => $value) {
            $order->{$key} = $value;
        }
        $order->save();

        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);


        return $order;
    }
}
