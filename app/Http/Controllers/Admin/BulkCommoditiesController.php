<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use App\InventoryLog;
use App\ModelLog;
use App\OldBulkWarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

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
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $queryType = $request->input('queryType');
        $containerId = $request->input('containerId');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        // 新表旧表对齐字段
        $newModel = new BulkWarehouseInventoryLog();
        $newFields = Schema::getColumnListing($newModel->getTable());

        $query = BulkWarehouseInventoryLog::query()->select($newFields)->whereIn('event', [
            InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,InventoryLog::EVENT_BULK_SCATTERED_CHANGE])
            ->where('warehouse_id', $warehouseId);

        // 旧表不存在的列 NULL 替代，用数组构造的查询字段 NULL 会被改成空字符串导致 SQL 错误，所以这里只能用 raw 手动列出所有字段
        $oldQuery = OldBulkWarehouseInventoryLog::query()->selectRaw('id,null,logable_type,logable_id,event,meta,warehouse_id,change_method,add_quantity,deduce_quantity,before_quantity,after_quantity,commodity_id,commodity_name,commodity_barcode,container_id,container,order_id,order_no,entry_id,entry_no,user_id,order_type,request_id,null,null,null,null,null,null,created_at,updated_at,null,null')->whereIn('event', [
            InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,InventoryLog::EVENT_BULK_SCATTERED_CHANGE])
            ->where('warehouse_id', $warehouseId)
            ->where('created_at', '<', '2024-01-01 00:00:00');

        // 此变量标识是否连表查询，如果有查询条件那么就连表查询
        $isUnionAll = false;
        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $commodityQuery = BulkCommodity::query();
            if (count($multiSkuOrBarCode) > 1) {
                $commodityQuery->whereIn('barCode', $multiSkuOrBarCode)
                                ->orWhereIn('SKU', $multiSkuOrBarCode);
            } else {
                $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                $commodityQuery->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                                ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
            }
            $commodityIds = $commodityQuery->pluck('id')->toArray();
            $query->whereIn('commodity_id', $commodityIds);
            $oldQuery->whereIn('commodity_id', $commodityIds);
            $isUnionAll = true;
        }

        if ($queryType) {
            if (in_array($queryType, array_column(BulkOutboundOrder::types(), 'type'))) {
                $query->where('order_type', $queryType);
                $oldQuery->where('order_type', $queryType);
            } else {
                $query->where('change_method', $queryType);
                $oldQuery->where('change_method', $queryType);
            }
            $isUnionAll = true;
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('created_at', [$from, $to]);
            $oldQuery->whereBetween('created_at', [$from, $to]);
            $isUnionAll = true;
        }

        if ($queryUserId) {
            $query->where('user_id', $queryUserId);
            $oldQuery->where('user_id', $queryUserId);
            $isUnionAll = true;
        }

        if ($containerId) {
            // 储位编号转为储位id
            $queryContainer = BulkWarehouseStorage::query()
                ->where(function (Builder $query) use ($containerId) {
                    $query->where('container_id', $containerId)
                        ->orWhere('letter_container_id', $containerId);
                })
                ->first();
            $containerId = $queryContainer->id ?? null;
            if ($containerId) {
                $query->where('container_id', 'like', "%$containerId%");
                $oldQuery->where('container_id', 'like', "%$containerId%");
                $isUnionAll = true;
            }
        }

        $query->orderBy('id', 'desc');
        $oldQuery->orderBy('id', 'desc');

        /** @psalm-suppress InvalidArgument */
        $newLogsQuery = $query->unionAll($oldQuery);
        // 合并两张表的查询
//        if ($isUnionAll) {
//            /** @psalm-suppress InvalidArgument */
//            $newLogsQuery = $query->unionAll($oldQuery);
//        } else {
//            $newLogsQuery = $query;
//        }

        $logs = $this->paginate($newLogsQuery, request('page', 1), request('perPage', 20));
//        $logs = $newLogsQuery->paginate(request('perPage', 20));
        // TODO 20200910 中英文临时处理
        $isChinese = \App::getLocale() == 'zh_CN';

        /** @psalm-suppress UndefinedInterfaceMethod  */
        $collect = $logs->getCollection()->transform(function ($log) use ($isChinese) {
            //获取商品信息
            //$commodity = BulkCommodity::withTrashed()->find($log->meta['commodity_id'] ?? $log->commodity_id);

            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;
                $log['count'] = $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity;

                switch ($log->change_method) {
                    case InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY:
                        $log['type'] =  $isChinese ? '小转大' : 'CHANGE TO BULK COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY:
                        $name = $log['add_quantity'] > 0 ? '零星上架' : '零星下架';
                        $log['type'] =  $isChinese ? $name : 'BULK SCATTER PUTAWAY';
                        break;
                    case InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY:
                        $log['type'] =  $isChinese ? '大转小' : 'CHANGE TO COMMON COMMODITY';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY:
                        $log['type'] =  $isChinese ? '头程入库' : 'BULK WAREHOUSE ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY:
                        $log['type'] =  $isChinese ? '退仓入库' : 'RETURN PLAN ENTRY';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE:
                        $log['type'] =  $isChinese ? '退仓计划删除' : 'RETURN PLAN DELETE';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD:
                        $log['type'] =  $isChinese ? '弃置' : 'BULK COMMODITY DISCARD';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER:
                        $log['type'] =  $isChinese ? '出库' : 'BULK OUTBOUND ORDER';
                        $log['type'] .=  '(' . $log->order_type . ')';
                        break;
                    case InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR:
                        $log['type'] =  $isChinese ? '换标' : 'BULK COMMODITY CHANGE BARCODE';
                        break;
                    case InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED:
                        $log['type'] =  $isChinese ? '异常货物认领' : 'ERROR COMMODITY MATCHED';
                        break;
                    default:
                        $log['type'] = $log->change_method;
                }
            }

            // 将返回的 container 内容替换为 join_container_id
            $log->container = $log->rawContainer() ?? $log->container;

            return $log;
        });


        /** @psalm-suppress UndefinedInterfaceMethod  */
        $logs->setCollection($collect->values());
        // $logs = new LengthAwarePaginator($collect, $collect->count(), 50);

        return $this->response($logs);
    }

    public function discardRecords(Request $request)
    {
        $this->validate($request, [
            'user_id' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $query = BulkCommodityDiscardRecord::query()
            ->with('storageContainer')
            ->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $query->whereIn('barCode', $multiSkuOrBarCode);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($container) {
            $query->whereHas('storageContainer', function (Builder $query) use ($container) {
                $query->where('container_id', $container)
                    ->orWhere('letter_container_id', $container);
            });
        }

        if ($tracking) {
            $query->where('tracking', $tracking);
        }

        /** @psalm-suppress UndefinedInterfaceMethod */
        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20))->toArray();
        $data = $records['data'];

        // 把返回的 container 替换为 join_container_id
        $formatData = [];
        foreach ($data as $record) {
            $record['container'] = $record['storage_container']['join_container_id'];
            unset($record['storage_container']);
            $formatData[] = $record;
        }
        $records['data'] = $formatData;

        return $this->response($records);
    }
}
