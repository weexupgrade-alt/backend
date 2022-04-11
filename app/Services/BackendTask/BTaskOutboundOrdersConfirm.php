<?php

namespace App\Services\BackendTask;

use App\DirectOrder;
use App\Exceptions\LogicException;

class BTaskOutboundOrdersConfirm extends BackendTaskService
{
    CONST TYPE = 'outbound_orders_confirm';

    protected static $type = self::TYPE;

    protected function initTargets(array $originTargets, $user, array $originParams) : array
    {
        $targets = [];
        foreach ($originTargets as $orderId) {
            $targets[$orderId] = [
            ];
        }
        return [$targets, $originParams, count($targets)];
    }

    protected function doJob($targetId, &$target)
    {
        $orderId = $targetId;

        //TODO 看看那个controller的findById， 确认是否要弄一个静态函数，而且放在哪个类里？

        protected function findById($id, $withTashed = false)
    {
        $query = clone $this->baseQuery;

        if ($withTashed) {
            $query = $query->withTrashed();
        }

        $row = \DB::table('outbound_orders')->where('id', $id)->first();

        if ($row && $row->order_type == 'direct_order') {
            $query->setModel((new DirectOrder()));
        }

        return $query->find($id);
    }

        if (!$order) {
            throw new LogicException('找不到订单' . $id);
        }

        if (!$order->shipping_channel_key) {
            throw new LogicException(__('exceptions.invalid-shipping-channel', ['key' => '']));
        }

        $order->runEvent('confirm');
    }
}
