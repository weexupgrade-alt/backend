<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Http\Requests\Admin\InventoryLogsController\IndexRequest;
use App\OldWarehouseInventoryLog;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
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
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());

        $startDate = null;
        $endDate = null;

        $oldModel = new OldWarehouseInventoryLog();
        // 新表旧表对齐字段
        $fields = Schema::getColumnListing($oldModel->getTable());

        $logsQuery = WarehouseInventoryLog::query()->select($fields)->with('commodity')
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
            });

        if ($containerId) {
            $logsQuery->where('container_id', $containerId);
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
        return $this->response($logs);
    }
}
