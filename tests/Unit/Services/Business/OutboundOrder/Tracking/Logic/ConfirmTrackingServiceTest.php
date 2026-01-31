<?php

namespace Tests\Unit\Services\Business\OutboundOrder\Tracking\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Business\OutboundOrder\Tracking\ConfirmTrackingService;
use Tests\TestCase;

class ConfirmTrackingServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $order = $this->createTransferOrderForTracking([
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        $this->createBoxWithTracking($order, 'TRACK001');
        $this->createBoxWithTracking($order, 'TRACK002');

        $service = ConfirmTrackingService::getService('confirm_tracking', [
            'id' => $order->id,
        ]);

        $result = $service->handle();

        $order = $order->refresh();
        $this->assertSame($order->id, $result->id);
        $this->assertSame(OutboundOrder::STATE_WAITING_FOR_SHIP, $order->state);
    }

    public function testRunSuccessWhenMissingSecondBoxTrackingTruck()
    {
        $order = $this->createTransferOrderForTracking([
            'shipping_channel_key' => OutboundOrder::TYPE_SHIPPING_CHANNEL_TRUCK,
        ]);

        $this->createBoxWithTracking($order, 'TRUCK001');
        $this->createBoxWithTracking($order, null);

        $service = ConfirmTrackingService::getService('confirm_tracking', [
            'id' => $order->id,
        ]);

        $result = $service->handle();

        $order = $order->refresh();
        $this->assertSame($order->id, $result->id);
        $this->assertSame(OutboundOrder::STATE_WAITING_FOR_SHIP, $order->state);
    }

    public function testRunWhenMissingTracking()
    {
        $order = $this->createTransferOrderForTracking([
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
        ]);

        $this->createBoxWithTracking($order, null);

        $service = ConfirmTrackingService::getService('confirm_tracking', [
            'id' => $order->id,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('outbound-orders.change-state.missing-tracking', [
            'boxIndex' => 1,
        ]));

        $service->handle();
    }

    public function testRunWhenOrderNotFound()
    {
        $service = ConfirmTrackingService::getService('confirm_tracking', [
            'id' => 9999999,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('outbound-orders.common.order-not-found'));

        $service->handle();
    }

    private function createTransferOrderForTracking(array $overrides = []): OutboundOrder
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

        $order->state = OutboundOrder::STATE_WAITING_FOR_TRACKING;
        $order->price_table = [
            'sum' => 10,
            'items' => [],
        ];

        foreach ($overrides as $key => $value) {
            $order->{$key} = $value;
        }

        $order->save();

        return $order;
    }

    private function createBoxWithTracking(OutboundOrder $order, ?string $trackingNo): OutboundOrderBox
    {
        /** @var OutboundOrderBox $box */
        $box = factory(OutboundOrderBox::class)->create([
            'order_id' => $order->id,
        ]);

        $box->tracking_no = $trackingNo;
        $box->save();

        return $box;
    }
}
