<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Http\Requests\Admin\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class InventoryLogsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryUserId = $request->input('queryUserId');
        $containerId = $request->input('containerId');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $changeMethod = $request->input('changeMethod');
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $startDate = null;
        $endDate = null;

        $logsQuery = WarehouseInventoryLog::query()
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
            ])
            ->with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc');

        if ($queryUserId) {
            $logsQuery->where('user_id', $queryUserId);
        }

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
            $logsQuery->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode) {
                $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                    if (count($multiSkuOrBarCode) > 1) {
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                            ->orWhereIn('SKU', $multiSkuOrBarCode);
                    } else {
                        $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                        $findCommodityQuery = Commodity::query()->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                            ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
                        $findCommodityCount = $findCommodityQuery->count();
                        //如果查询数量小于100，则使用in查询，否则like查询。解决子查询时查询不会命中索引问题
                        if ($findCommodityCount < 100) {
                            $findCommodityIds = $findCommodityQuery->select("id")->pluck("id");
                            $query->whereIn('id', $findCommodityIds);
                        } else {
                            $query->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                                ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
                        }
                    }
                });
            });
        }

        //变更方式
        if ($changeMethod) {
            if (in_array($changeMethod, array_column(BulkOutboundOrder::types(), 'type'))) {
                $logsQuery->where('order_type', $changeMethod);
            } else {
                if (($newChangeMethod = InventoryLog::getCombineAfterChangeMethod($changeMethod)) && !empty($newChangeMethod)) {
                    $logsQuery->whereIn('change_method', $newChangeMethod);
                } elseif (in_array($changeMethod, [WarehouseInventoryLog::SCATTERED_PUT_AWAY_ADD, WarehouseInventoryLog::SCATTERED_PUT_AWAY_SUB])) {
                    $logsQuery->where('change_method', InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY)
                        ->where($changeMethod == WarehouseInventoryLog::SCATTERED_PUT_AWAY_ADD ? 'add_quantity' : 'deduce_quantity', '>', 0);
                } else {
                    $logsQuery->where('change_method', $changeMethod);
                }
            }
        }

        if ($containerId) {
            // 储位编号转为储位id
            //$logsQuery->where('container_id', $containerId);
            $logsQuery->whereIn('container_id', function ($query) use ($warehouseId, $containerId) {
                return $query->from((new WarehouseStorage())->getTable())->select(DB::Raw('id::varchar'))->where('warehouse_id', $warehouseId)
                    ->where(function ($query) use ($containerId) {
                        $query->where('container_id', $containerId)->orWhere('letter_container_id', $containerId);
                    });
            });
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $logsQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($queryType == 'in') {
            $logsQuery->where('add_quantity', '>', 0);
        }

        if ($queryType == 'out') {
            $logsQuery->where('deduce_quantity', '>', 0);
        }

        $logs = $logsQuery->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $containerIds = $logs->pluck('container_id')->filter(function ($value) {
            // 过滤非 int 类型的记录
            return is_numeric($value);
        });

        // 批量查询储位
        $containers = WarehouseStorage::query()
            ->whereIn('id', $containerIds)
            ->get();

        // 把 containers 变为以 id 为下标的数组
        $containers = collect($containers)->keyBy('id');

        /** @psalm-suppress UndefinedInterfaceMethod */
        $collect = $logs->getCollection()->transform(function ($log) use ($containers) {
            if ($log->commodity_id) {
                $log['user_id'] = $log->user_id;
                $log['name'] = $log->commodity_name;
                $log['bar_code'] = $log->commodity_barcode;
                $log['count'] = $log->add_quantity > 0 ? $log->add_quantity : $log->deduce_quantity;
            }

            // 将返回的 container 内容替换为 join_container_id
            // 如果 container_id 为数字，从 containers 中获取 join_container_id
            if (is_numeric($log->container_id) && isset($containers[$log->container_id])) {
                $log->container = $containers[$log->container_id]->join_container_id;
                $log->container_id = $containers[$log->container_id]->join_container_id;
            } else {
                // 如果 container_id 为非数字类型通过 rawContainer 来获取储位编号
                $rawContainer = $log->rawContainer();
                $log->container = $rawContainer ?? $log->container;
                $log->container_id = $rawContainer ?? $log->container;
            }

            return $log;
        });

        /** @psalm-suppress UndefinedInterfaceMethod */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }
}
