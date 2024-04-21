<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Http\Requests\Admin\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\OldWarehouseInventoryLog;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryLogsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryUserId = $request->input('queryUserId');
        $containerId = $request->input('containerId');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        if (empty($warehouseId)) {
            $warehouseId = Commodity::currentWarehouse();
        }

        $startDate = null;
        $endDate = null;

        $oldModel = new OldWarehouseInventoryLog();
        // 新表旧表对齐字段
        $fields = Schema::getColumnListing($oldModel->getTable());

        // 此变量标识是否连表查询，如果有查询条件那么就连表查询
        $isUnionAll = false;
        $logsQuery = WarehouseInventoryLog::query()->select($fields)->with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->whereHas('commodity', function (Builder $query) use ($queryUserId, $multiSkuOrBarCode, &$isUnionAll) {
                if ($queryUserId) {
                    $query->where('user_id', $queryUserId);
                    $isUnionAll = true;
                }

                if ($multiSkuOrBarCode) {
                    $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
                    $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                            ->orWhereIn('SKU', $multiSkuOrBarCode);
                    });
                    $isUnionAll = true;
                }
            });
        $oldLogsQuery = OldWarehouseInventoryLog::query()->select($fields)->with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->whereHas('commodity', function (Builder $query) use ($queryUserId, $multiSkuOrBarCode) {
                if ($queryUserId) {
                    $query->where('user_id', $queryUserId);
                }

                if ($multiSkuOrBarCode) {
                    $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
                    $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                              ->orWhereIn('SKU', $multiSkuOrBarCode);
                    });
                }
            })->where('created_at', '<', '2024-01-01 00:00:00');

        if ($containerId) {
            $logsQuery->where('container_id', $containerId);
            $oldLogsQuery->where('container_id', $containerId);
            $isUnionAll = true;
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $logsQuery->whereBetween('created_at', [$from, $to]);
            $oldLogsQuery->whereBetween('created_at', [$from, $to]);
            $isUnionAll = true;
        }

        if ($queryType == 'in') {
            $logsQuery->where('add_quantity', '>', 0);
            $oldLogsQuery->where('add_quantity', '>', 0);
            $isUnionAll = true;
        }

        if ($queryType == 'out') {
            $logsQuery->where('deduce_quantity', '>', 0);
            $oldLogsQuery->where('deduce_quantity', '>', 0);
            $isUnionAll = true;
        }

        /** @psalm-suppress InvalidArgument */
        $newLogsQuery = $logsQuery->unionAll($oldLogsQuery);
        // 合并两张表的查询
//        if ($isUnionAll) {
//            /** @psalm-suppress InvalidArgument */
//            $newLogsQuery = $logsQuery->unionAll($oldLogsQuery);
//        } else {
//            $newLogsQuery = $logsQuery;
//        }

        $logs = $this->paginate($newLogsQuery, request('page', 1), request('perPage', 20));
        return $this->response($logs);
    }
}
