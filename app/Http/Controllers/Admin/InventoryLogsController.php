<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use App\WarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class InventoryLogsController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $queryUserId = $request->input('queryUserId');
        $containerId = $request->input('containerId');
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $startDate = null;
        $endDate = null;

        $logsQuery = WarehouseInventoryLog::query()->with('commodity')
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
