<?php

namespace App\Services\BackendTask;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

class BTaskOutboundOrdersConfirm extends BackendTaskService
{
    CONST TYPE = 'outbound_orders_confirm';

    protected static $type = self::TYPE;

    public static function validTargetsQuery(Builder $query)
    {
        $validated = false;
        //如果没有选定草稿状态来生成任务，则抛错
        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && $where["column"] == "state" && !empty($where["value"])) {
                if (OutboundOrder::STATE_DRAFT === $where["value"]) {
                    $validated = true;
                }
                break;
            }
        }

        if (true !== $validated) {
            Helper::writeLog(static::$logFile, 'validTargetsQuery Query failed:'.$query->toSql());
            throw new \Exception('The Query is not validated to make a task.');
        }
    }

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
        //TODO 要测试一下这个tryResetOrderModel。在controller里面也要测试！！！！！
        OutboundOrder::tryResetOrderModel($query, $orderId);
        $order = $query->find($orderId);

        if (!$order || !$order->canRunEvent('confirm')) {
            //TODO 需要测试这里的逻辑：当标的已和任务不匹配，算任务结束
            //如果当前状态不符合，证明该标的已不匹配该任务，应该算任务结束。
            null;
        }else {
            $order->runEvent('confirm');
        }

        return 1;
    }
}
