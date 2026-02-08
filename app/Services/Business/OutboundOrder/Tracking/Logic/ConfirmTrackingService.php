<?php

namespace App\Services\Business\OutboundOrder\Tracking\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\OutboundOrder\Tracking\Validator\ConfirmTrackingValidate;
use App\Services\Business\ServiceAbstract;

/**
 * 批量中转订单：确认发货的 service
 */
class ConfirmTrackingService extends ServiceAbstract
{
    public array $rules = [
        ConfirmTrackingValidate::class,
    ];

    /**
     * @throws LogicException
     */
    protected function run(): OutboundOrder
    {
        $id = $this->data['id'];
        /** @var OutboundOrder|null $order */
        $order = OutboundOrder::query()->find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        $channel = $order->shipping_channel_key;
        foreach ($order->boxes()->get() as $boxIndex => $box) {
            if (is_null($box->tracking_no)) {
                if ($channel == OutboundOrder::TYPE_SHIPPING_CHANNEL_TRUCK && $boxIndex != 0) {
                    continue;
                }
                throw new LogicException(Helper::trans('outbound-orders.change-state.missing-tracking', [
                    'boxIndex' => (int)$boxIndex + 1,
                ]));
            }
        }

        $order->runEvent('confirm_tracking');

        return $order;
    }
}
