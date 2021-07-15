<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use App\ModelLog;
use Illuminate\Http\Request;

class BulkCommoditiesController extends BaseController
{
    use AdminCommoditiesController;

    protected function getResourceModelName()
    {
        return BulkCommodity::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-commodities';
    }

    public function storageRecords(Request $request)
    {
        $queryCommodityName = $request->input('queryCommodityName');
        $queryType = $request->input('queryType');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = ModelLog::where('event', 'bulk-commodity-storage-change')
            ->where('warehouse_id', $warehouseId);

        if ($queryCommodityName) {
            $commodity = BulkCommodity::where('barCode', $queryCommodityName)->first();
            if ($commodity) {
                $query->whereRaw("meta::json->>'commodity_id'=?", $commodity->id);
            }
        }

        $logs = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        $collect = $logs->getCollection()->transform(function ($log) use ($isChinese) {
            //获取商品信息
            $commodity = BulkCommodity::withTrashed()->find($log->meta['commodity_id'] ?? $log->commodity_id);

            if (isset($commodity)) {
                $log['user_id'] = $commodity->user_id;
                $log['name'] = $commodity->declareName;
                $log['bar_code'] = $commodity->barCode;

                if (isset($log->meta['entry_id'])) {
                    $log['type'] = $isChinese ? '头程入库' : 'Inbound Shipment Increase';
                    $log['count'] = $log->meta['after_count'] ?? $log->after_quantity - $log->meta['before_count'] ?? $log->before_quantity;
                } elseif (isset($log->meta['order_id'])) {
                    $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'] ?? $log->order_id)->first();
                    $log['type'] = empty($order) ? "" : $order->type;
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                    $log['type'] = $isChinese ? '弃置' : 'Dispose';
                    $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                }
                // elseif ($log->meta['before_count'] ?? $log->before_quantity > $log->meta['after_count'] ?? $log->after_quantity) {
                //     $log['type'] = $isChinese ? '大转小' : 'Bulk to Dropshipping';
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // } else {
                //     $log['type'] = $isChinese ? '退仓入库' : 'Transfer Shipment Increase';
                //     $log['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                // }

                // if (isset($log->meta['change-type']) && $log->meta['change-type'] == 'delete-plan') {
                //     $log['type'] = $isChinese ? '储位清空' : 'Storage Unit Clear';
                //     $log['count'] = $log->meta['count'];
                // }
            }

            return $log;
        });

        if ($queryType) {
            $collect = $collect->filter(function ($log) use ($queryType) {
                return $log['type'] == strtolower($queryType);
            });
        }

        if ($queryUserId) {
            $collect = $collect->filter(function ($log) use ($queryUserId) {
                return $log['user_id'] == $queryUserId;
            });
        }

        $logs->setCollection($collect->values());
        // $logs = new LengthAwarePaginator($collect, $collect->count(), 50);

        return $this->response($logs);
    }

    public function discardRecords(Request $request)
    {
        $barCode = $request->input('barCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = BulkCommodityDiscardRecord::query()->where('warehouse_id', $warehouseId);

        if ($barCode) {
            $query->where('barCode', $barCode);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($container) {
            $query->where('container', $container);
        }

        if ($tracking) {
            $query->where('tracking', $tracking);
        }
        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response($records);
    }
}
