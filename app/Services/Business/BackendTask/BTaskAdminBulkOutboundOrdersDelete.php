<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated
 */
class BTaskAdminBulkOutboundOrdersDelete extends BackendTaskService
{
    public const TYPE = 'admin_bulk_outbound_orders_delete';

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
            if (isset($where["column"]) && $where["column"] == "state" && !empty($where["value"])) {
                if (!in_array($where['value'], OutboundOrder::adminCanNotDeleteStates())) {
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
        Helper::deprecatedLog("BTaskAdminBulkOutboundOrdersDelete");
        $orderId = $targetId;

        //必须限定当前用户
        $query = OutboundOrder::query();
        $order = $query->find($orderId);

        if (!$order) {
            //算任务结束。
            null;
        } elseif (!$order->canAdminDelete()) {
            throw new LogicException(Helper::trans('b-task-admin-bulk-outbound-orders-delete.do-job.order-status-not-allowed-delete'));
        } else {
            if ($order->canAdminDelete()) {
                $order->delete();
            }
        }

        return 1;
    }
}
