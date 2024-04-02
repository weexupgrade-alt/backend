<?php

namespace App\Services\BackendTask;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;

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
        $orderId = $targetId;

        //必须限定当前用户
        $query = BulkOutboundOrder::query()->where('user_id', $this->model->user_id);
        $order = $query->find($orderId);

        //在异步环境下，需要考虑一些并发情况
        if (!$order) {
            throw new LogicException('该订单已被删除。');
        } else {
            // 记录 BackendTask 的模型ID，用于异步打水印更新任务情况
            /** @var BulkOutboundOrder $order */
            $order->backendTaskId = $this->model->id;
            $order->confirm();
        }

        // 大宗订单类型需要打水印时，返回成功数量为 0 ，在打水印成功后异步更新成功失败数量
        // 不需要打水印的订单类型：批量中转 ，返回成功数量为 1
        return $order->canMarkBarcodes() ? 0 : 1;
    }
}
