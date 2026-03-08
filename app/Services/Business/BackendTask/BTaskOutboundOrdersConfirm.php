<?php

namespace App\Services\Business\BackendTask;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Global\SysLock\SimpleRoughLock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Redis;

class BTaskOutboundOrdersConfirm extends BackendTaskService
{
    public const TYPE = 'outbound_orders_confirm';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $detailsSelects = ['orderId as target_name'];

    protected static $action = 'confirm';

    public static $concurrency = 5; //并发任务数 调整至 5 可并发 https://github.com/zipto/backend-app/issues/4166

    public static function validTargetsQuery(Builder $query)
    {
        $validatedState = false;
        $validatedWarehouse = false;

        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && in_array($where["column"], ['state', 'outbound_orders.state']) && !empty($where["value"])) {
                if (OutboundOrder::STATE_DRAFT === $where["value"]) {
                    $validatedState = true;
                }
            } elseif (isset($where["column"]) && $where["column"] == "warehouse_id" && !empty($where["value"])) {
                $validatedWarehouse = true;
            }
        }

        if (true !== $validatedState || true !== $validatedWarehouse) {
            Helper::writeLog(static::$logFile, 'validTargetsQuery Query failed:' . $query->toSql());
            throw new \Exception('The Query is not validated to make a task.');
        }
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        $orderId = $targetId;
        // 查询该子任务是否已经被锁定
        try {
            SimpleRoughLock::banByLockEX(SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $orderId);
        } catch (LogicException $e) {
            // 如果这里是重复创建已经被抛异常出去了 应该还是需要记录极端情况下在清除确认中订单状态的并发问题的锁
            // 创建确认开始时间热 key 只保留 5 分钟，飞书群确定 202506241800
            // 遵循：业务实体:实体标识:实体属性 这种格式，比如 outbound_order:{id}:confirming
            $key = "outbound_order:{$orderId}:confirm_at";
            Redis::setex($key, 300, now()->toDateTimeString());
            Helper::writeLog(static::$logFile, 'doJob banByLockEX failed: ' . $e->getMessage());
            throw new LogicException($e->getMessage());
        }
        //必须限定当前用户
        /**
         * @var OutboundOrder $order
         */
        $order = OutboundOrder::query()->where('user_id', $this->model->user_id)->find($orderId);

        if (!$order) {
            throw new LogicException(Helper::trans('btask-outbound-orders-confirm.do-job.order-deleted'));
        } else {
            if ($order->isPlatformOrder()) {
                throw new LogicException(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
            }
            // 临时设置当前后台任务ID，以便在触发事件时传递给 Kafka 消息
            OutboundOrder::$currentBackendTaskId = $this->model->id;
            try {
                $order->runEvent('confirming');
            } finally {
                OutboundOrder::$currentBackendTaskId = null;
            }
        }

        return 1;
    }
}
