<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\SfCustomerLabelOrderDeleteStatus;
use App\Jobs\SfExpress\SfTransferOrderDeleteStatus;
use App\Jobs\Temu\CustomerLabelOrderDeleteStatus;
use App\Jobs\Temu\OrderDeleteStatus;
use App\Jobs\Tiktok\CustomerLabelOrderRequestCancel;
use App\Jobs\Tiktok\OrderRequestCancel;
use App\OutboundOrder;
use App\ShippingOrder;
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

        /** @var OutboundOrder|null $order */
        $order = OutboundOrder::find($orderId);

        if (!$order) {
            //算任务结束。
            null;
        } elseif (!$order->adminCanDelete()) {
            throw new LogicException(Helper::trans('b-task-admin-outbound-orders-delete.do-job.order-state-not-allowed-delete'));
        } else {
            if ($order->isTemuOrder()) {
                if (!$order->isSmallOrder()) {
                    CustomerLabelOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-admin-delete-status')->afterCommit();
                } else {
                    OrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-admin-delete-status')->afterCommit();
                }
            } elseif ($order->isTiktokOrder()) {
                if (!$order->isSmallOrder()) {
                    CustomerLabelOrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-request-cancel')->afterCommit();
                } else {
                    OrderRequestCancel::dispatch($order, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-request-cancel')->afterCommit();
                }
            } elseif ($order->isSfOrder()) {
                if ($order->order_type == ShippingOrder::TYPE_CUSTOMER_LABEL) {
                    SfCustomerLabelOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('sf-express:customer-label-order-admin-delete-status')->afterCommit();
                } elseif ($order->isTransfer()) {
                    SfTransferOrderDeleteStatus::dispatch($order, $order->state, $order->state, Helper::getCurrentRequestUUidAndUserAndRoleName())
                        ->onQueue('sf-express:transfer-order-admin-delete-status')->afterCommit();
                }
            } else {
                $order->delete();
            }
        }

        return 1;
    }
}
