<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

class BTaskAdminOutboundOrdersDelete extends BackendTaskService
{
    public const TYPE = 'admin_outbound_orders_delete';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $detailsSelects = ['orderId as target_name'];

    protected static $userType = AdminUser::class;

    protected static $action = 'delete';

    public static function validTargetsQuery(Builder $query)
    {
        $validatedState = false;
        $validatedWarehouse = false;

        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && in_array($where["column"], ['state', 'outbound_orders.state']) && !empty($where["value"])) {
                if (in_array($where["value"], OutboundOrder::adminCanDeleteStates())) {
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

        $order = OutboundOrder::query()->find($orderId);

        if (!$order) {
            //算任务结束。
            null;
        } elseif (!$order->adminCanDelete()) {
            throw new LogicException(Helper::trans('b-task-admin-outbound-orders-delete.do-job.order-state-not-allowed-delete'));
        } else {
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($orderId);
            }
            $order->delete();
        }

        return 1;
    }
}
