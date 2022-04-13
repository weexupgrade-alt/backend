<?php

namespace App\Services\BackendTask;

use App\OutboundOrder;
use App\User;

class BTaskOutboundOrdersDelete extends BackendTaskService
{
    CONST TYPE = 'outbound_orders_delete';

    protected static $type = self::TYPE;

    protected function validAndInitData(array $originTargets, $user, array $originParams) : array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target) : int
    {
        $orderId = $targetId;
        //TODO 上锁

        //必须限定当前用户
        $query = OutboundOrder::query()->where('user_id', $this->model->user_id);
        $order = $query->canDeleted()->find($orderId);

        if (!$order) {
            //如果当前状态不符合，证明该标的已不匹配该任务，应该算任务结束。
            null;
        }else {
            $order->delete();
        }

        return 1;
    }
}
