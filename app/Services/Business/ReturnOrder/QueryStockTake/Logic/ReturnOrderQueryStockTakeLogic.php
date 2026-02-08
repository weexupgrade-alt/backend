<?php

namespace App\Services\Business\ReturnOrder\QueryStockTake\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\ReturnOrder;
use App\Services\Business\ReturnOrder\QueryStockTake\Validator\ReturnOrderQueryStockTakeValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Global\Validation\WarehouseAcl;

class ReturnOrderQueryStockTakeLogic extends ServiceAbstract
{
    public array $rules = [
        ReturnOrderQueryStockTakeValidate::class
    ];

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        // 原始 tracking
        $tracking = $data['queryOrderId1'] ?? '';
        $formatedTrackings = Helper::formatTracking($tracking);

        // 若所有条件都不匹配，则验证失败
        if (!$formatedTrackings['result']) {
            throw new LogicException(Helper::trans('geometry-externally.upload-post.tracking-invalid'), 422);
        }

        // 扫描进来的原始orderID或Tracking
        $queryOrderId1 = $formatedTrackings['originalTrackingNo'] ?? '';
        // 使用tracking规范自动调整的Tracking
        $queryOrderId2 = $formatedTrackings['formatedTrackingNo'] ?? '';
        $commit = $data['commit'] ?? null;

        $items = [];

        if ($commit && $queryOrderId1) {
            $order = ReturnOrder::with('items.commodity')->with('items.orderable')
                ->where('orderId', $queryOrderId1)
                ->orWhere('tracking_no', $queryOrderId1)
                ->orWhere('orderId', $queryOrderId2)
                ->orWhere('tracking_no', $queryOrderId2)
                ->first();
            if ($order) {
                // 检查订单所在仓库与当前登录仓库是否一致
                WarehouseAcl::validateOrderWarehouseOwnership($order->warehouse_id);

                $items = $order->items;
                //显性显示出stocktake
                $items->append('stocktake');
                $items->each(function ($item) {
                    $item->orderable->items->each(function ($item) {
                        $item->append('stocktake');
                    });
                });
                return $items->toArray();
            }
            return $items;
        }

        return compact('queryOrderId1', 'items');
    }
}
