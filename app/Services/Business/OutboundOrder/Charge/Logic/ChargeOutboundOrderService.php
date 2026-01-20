<?php

namespace App\Services\Business\OutboundOrder\Charge\Logic;

use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\OutboundOrder\Charge\Validator\ChargeOutboundOrderValidate;
use App\Services\Business\ServiceAbstract;

class ChargeOutboundOrderService extends ServiceAbstract
{
    public array $rules = [
        ChargeOutboundOrderValidate::class,
    ];

    /**
     * @throws LogicException
     */
    protected function run(): OutboundOrder
    {
        $id = $this->data['id'];
        $order = OutboundOrder::query()->find($id);
        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        try {
            $order->charge();
        } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
            if ($order->canRunEvent('deduce_failed')) {
                $order->runEvent('deduce_failed');
            }
            throw new LogicException(Helper::trans('scan-order.charge.deduction-failed', ['message' => $e->getMessage()]));
        }

        return $order;
    }
}
