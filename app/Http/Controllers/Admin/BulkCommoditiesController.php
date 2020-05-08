<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\Commodity;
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

        $logs = $query->orderBy('id', 'desc')->paginate(50);

        foreach ($logs as $key => $log) {
            //获取商品信息
            $commodity = BulkCommodity::withTrashed()->find($log->meta['commodity_id']);

            if (isset($commodity)) {
                $logs[$key]['user_id'] = $commodity->user_id;
                $logs[$key]['name'] = $commodity->declareChineseName;
                $logs[$key]['bar_code'] = $commodity->barCode;

                if (isset($log->meta['entry_id'])) {
                    $logs[$key]['type'] = '头程入库';
                    $logs[$key]['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                } elseif (isset($log->meta['order_id'])) {
                    $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'])->first();
                    $logs[$key]['type'] = empty($order) ? "" : $order->type;
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                    $logs[$key]['type'] = '弃置';
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } elseif ($log->meta['before_count'] > $log->meta['after_count']) {
                    $logs[$key]['type'] = '大转小';
                    $logs[$key]['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                } else {
                    $logs[$key]['type'] = '退仓入库';
                    $logs[$key]['count'] = $log->meta['after_count'] - $log->meta['before_count'];
                }

                if (isset($log->meta['change-type']) && $log->meta['change-type'] == 'delete-plan') {
                    $logs[$key]['type'] = '储位清空';
                    $logs[$key]['count'] = $log->meta['count'];
                }
            }
        }

        if ($queryType) {
            $logs = $logs->filter(function ($log) use ($queryType) {
                return $log['type'] == strtolower($queryType);
            });
        }

        if ($queryUserId) {
            $logs = $logs->filter(function ($log) use ($queryUserId) {
                return $log['user_id'] == $queryUserId;
            });
        }

        return view('admin.commodities.storage_records', compact(
            'logs',
            'queryCommodityName',
            'queryUserId',
            'warehouseId'
        ));
    }

    public function discardRecords(Request $request)
    {
        $barCode = $request->input('barCode', '');
        $userId = $request->input('user_id', '');
        $container = $request->input('container', '');
        $tracking = $request->input('tracking', '');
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
        $records = $query->orderBy('id', 'desc')->paginate(50);

        return view('admin.commodities.discard_records', compact(
            'records',
            'barCode',
            'container',
            'userId',
            'tracking',
            'warehouseId'
        ));
    }
}
