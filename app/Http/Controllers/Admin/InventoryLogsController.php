<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use Carbon\Carbon;
use Illuminate\Http\Request;

class InventoryLogsController extends BaseController
{
    public function index(Request $request)
    {
        $queryUserId = $request->input('queryUserId');
        $queryBarcode = $request->input('queryBarcode');
        $querySKU = $request->input('querySKU');
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $startDate = null;
        $endDate = null;

        $logs_query = InventoryLog::with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->whereHas('commodity', function ($query) use ($queryUserId, $queryBarcode, $querySKU) {
                if ($queryUserId) {
                    $query->where('user_id', $queryUserId);
                }

                if ($queryBarcode) {
                    $query->where('barCode', $queryBarcode);
                }

                if ($querySKU) {
                    $query->where('SKU', $querySKU);
                }
            });


        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $logs_query->whereBetween('created_at', [$from, $to]);
        }

        if ($queryType == 'in') {
            $logs_query->where('addQuantity', '>', 0);
        }

        if ($queryType == 'out') {
            $logs_query->where('deduceQuantity', '>', 0);
        }

        $logs = $logs_query->paginate(50);
        return view('admin.inventory-logs.index', compact(
            'logs',
            'queryUserId',
            'queryBarcode',
            'querySKU',
            'queryType',
            'queryDateRange',
            'startDate',
            'endDate',
            'warehouseId'
        ));
    }
}
