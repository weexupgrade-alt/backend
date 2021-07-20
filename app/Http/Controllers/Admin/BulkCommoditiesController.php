<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use App\InventoryLog;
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

        $query = ModelLog::where('event', InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE)
            ->where('warehouse_id', $warehouseId);

        if ($queryCommodityName) {
            // $commodity = BulkCommodity::where('barCode', $queryCommodityName)->first();
            // if ($commodity) {
            //     $query->whereRaw("meta::json->>'commodity_id'=?", $commodity->id);
            // }
            $query->where('commodity_barcode', $queryCommodityName);
        }

        if ($queryType) {
            // $collect = $collect->filter(function ($log) use ($queryType) {
            //     return $log['type'] == strtolower($queryType);
            // });
            $query->where('change_method', $queryType);
        }

        if ($queryUserId) {
            // $collect = $collect->filter(function ($log) use ($queryUserId) {
            //     return $log['user_id'] == $queryUserId;
            // });

            $query->where('user_id', $queryUserId);
        }

        $logs = $query->orderBy('id', 'desc')->paginate(request('perPage', 20));
        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        $collect = $logs->getCollection()->transform(function ($log) use ($isChinese) {
            //获取商品信息
            //$commodity = BulkCommodity::withTrashed()->find($log->meta['commodity_id'] ?? $log->commodity_id);

            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;

                // if (isset($log->meta['entry_id'])) {
                //     $log['type'] = $isChinese ? '头程入库' : 'Inbound Shipment Increase';
                //     $log['count'] = $log->meta['after_count'] ?? $log->after_quantity - $log->meta['before_count'] ?? $log->before_quantity;
                // } elseif (isset($log->meta['order_id'])) {
                //     $order = BulkOutboundOrder::where('orderId', $log->meta['order_id'] ?? $log->order_id)->first();
                //     $log['type'] = empty($order) ? "" : $order->type;
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // } elseif (isset($log->meta['change-type']) && $log->meta['change-type'] == 'discard') {
                //     $log['type'] = $isChinese ? '弃置' : 'Dispose';
                //     $log['count'] = $log->meta['before_count'] - $log->meta['after_count'];
                // }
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


                $log['count'] = $log->add_quantity > 0 ?  $log->add_quantity : $log->deduce_quantity;
                switch($log->change_method) {
                    case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY :
                        $log['type'] =  $isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY :
                        $log['type'] =  $isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY :
                        $log['type'] =  $isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY :
                        $log['type'] =  $isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE :
                        $log['type'] =  $isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD :
                        $log['type'] =  $isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER :
                        $log['type'] =  $isChinese ? '出库' : 'BULK OUTBOUND ORDER';
                        break;
                    case  InventoryLog:: CHANGE_METHOD_RETURN_PLAN_ERROR:
                        $log['type'] =  $isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                        break;
                    default:
                        $log['type'] = $log->change_method;
                }
            }

            return $log;
        });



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
