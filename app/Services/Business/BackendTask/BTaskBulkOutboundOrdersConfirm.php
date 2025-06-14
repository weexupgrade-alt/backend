<?php

namespace App\Services\Business\BackendTask;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;

/**
 * @deprecated 都走 BTaskOutboundOrdersConfirm.php 了
 */
class BTaskBulkOutboundOrdersConfirm extends BackendTaskService
{
    public const TYPE = 'bulk_outbound_orders_confirm';

    protected static $type = self::TYPE;

    protected static $targetType = BulkOutboundOrder::class;

    protected static $detailsSelects = ['orderId as target_name'];

    protected static $action = 'confirm';

    public static function validTargetsQuery(Builder $query)
    {
        $validatedState = false;
        $validatedWarehouse = false;

        $wheres = $query->getQuery()->wheres;
        foreach ($wheres as $where) {
            if (isset($where["column"]) && $where["column"] == "state" && !empty($where["value"])) {
                if (BulkOutboundOrder::STATE_DRAFT === $where["value"]) {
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
        Helper::deprecatedLog("BTaskBulkOutboundOrdersConfirm");

        $orderId = $targetId;

        //必须限定当前用户
        $query = BulkOutboundOrder::query()->where('user_id', $this->model->user_id);
        $order = $query->find($orderId);

        //在异步环境下，需要考虑一些并发情况
        if (!$order) {
            throw new LogicException(Helper::trans('bulk-outbound-orders-confirm.do-job.order-deleted'));
        } else {
            // 记录 BackendTask 的模型ID，用于异步打水印更新任务情况
            /** @var BulkOutboundOrder $order */
            $order->backendTaskId = $this->model->id;
            $order->confirm();
        }

        // 大宗储位3.0 之前，打水印成功，订单才视为确认成功
        // 大宗储位3.0 后，打水印是放到了锁定到库存、生成下架方案之后。比如某个订单由于缺货，未有生成下架方案，一直没有打水印，订单也会是确认成功（状态为：等待分拣 ）。
        // 即使订单在打水印环节多次失败，将会由 kafka 任务置为草稿，所以是符合预期的。
        // 所以这里直接返回 1。
        return 1;
    }
}
