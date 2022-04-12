<?php

namespace App\Services\BackendTask;

use App\OutboundOrder;
use App\User;

class BTaskOutboundOrdersConfirm extends BackendTaskService
{
    CONST TYPE = 'outbound_orders_confirm';

    protected static $type = self::TYPE;

    protected function validAndInitData(array $originTargets, $user, array $originParams) : array
    {
        $targets = [];
        foreach ($originTargets as $targetId) {
            $targets[$targetId] = [
            ];
        }
        return [$targets, $originParams, count($targets)];
    }

    protected function doJob($targetId, &$target) : int
    {
        $orderId = $targetId;
        //TODO 上锁

        //必须限定当前用户
        $query = OutboundOrder::query()->where('user_id', $this->model->user_id);

        //TODO 要测试一下这个tryResetOrderModel。在controller里面也要测试！！！！！
        OutboundOrder::tryResetOrderModel($query, $orderId);
        $order = $query->findOrFail($orderId);

        if (!$order->canRunEvent('confirm')) {
            //如果当前状态不符合，证明该标的已不匹配该任务，应该算任务结束。
            null;
        }else {
            $order->runEvent('confirm');
        }

        return 1;
    }
}
