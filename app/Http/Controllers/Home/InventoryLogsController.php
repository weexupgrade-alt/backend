<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Http\Requests\Home\InventoryLogsController\IndexRequest;
use App\InventoryLog;
use App\OldWarehouseInventoryLog;
use App\Services\ExcelWriter\InventoryLogWriter;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Auth;
use Excel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryLogsController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');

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
            ->hideAutoOperation()
            ->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode, &$isUnionAll) {
                $query->where('user_id', Auth::user()->id);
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
            ->hideAutoOperation()
            ->whereHas('commodity', function (Builder $query) use ($multiSkuOrBarCode) {
                $query->where('user_id', Auth::user()->id);
                if ($multiSkuOrBarCode) {
                    $multiSkuOrBarCode = \explode(',', $multiSkuOrBarCode);
                    $query->where(function (Builder $query) use ($multiSkuOrBarCode) {
                        $query->whereIn('barCode', $multiSkuOrBarCode)
                            ->orWhereIn('SKU', $multiSkuOrBarCode);
                    });
                }
            })->where('created_at', '<', '2024-01-01 00:00:00');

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

        // 合并两张表的查询
        $newLogsQuery = $logsQuery->unionAll($oldLogsQuery);
//        if ($isUnionAll) {
//            // 合并两张表的查询
//            $newLogsQuery = $logsQuery->unionAll($oldLogsQuery);
//        } else {
//            $newLogsQuery = $logsQuery;
//        }

        if ($exportExcel) {
            return (new InventoryLogWriter($newLogsQuery->with('warehouse')->get(), auth()->user()->id . '-出入库记录.csv'))->download();
        }

        $logs = $newLogsQuery->paginate(request('perPage', 20));
        return $this->response($logs);
    }
}
