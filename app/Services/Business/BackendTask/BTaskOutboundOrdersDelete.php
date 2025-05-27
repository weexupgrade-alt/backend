<?php

namespace App\Services\Business\BackendTask;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

class BTaskOutboundOrdersDelete extends BackendTaskService
{
    public const TYPE = 'outbound_orders_delete';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $detailsSelects = ['orderId as target_name'];

    protected static $action = 'delete';

    public static function validTargetsQuery(Builder $query)
    {
        $validatedState = false;
        $validatedWarehouse = false;

        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && in_array($where["column"], ['state', 'outbound_orders.state']) && !empty($where["value"])) {
                if (in_array($where["value"], OutboundOrder::canDeleteStates())) {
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

        //必须限定当前用户
        /**
         * @var OutboundOrder $order
         */
        $order = OutboundOrder::query()->where('user_id', $this->model->user_id)->find($orderId);

        if (!$order) {
            null;
        } elseif (!$order->canDelete()) {
            throw new LogicException(Helper::trans('backend-task.outbound-orders-delete.do-job.order-state-not-allowed-delete'));
        } else {
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($orderId);
            }
            if ($order->isPlatformOrder()) {
                throw new LogicException(Helper::trans('backend-task.outbound-orders-delete.do-job.platform-order-cannot-delete-here'));
            }
            $order->delete();
        }

        return 1;
    }
}
