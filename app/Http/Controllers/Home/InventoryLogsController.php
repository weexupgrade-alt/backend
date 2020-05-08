<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\InventoryLog;
use App\Services\ExcelWriter\InventoryLogWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Auth;
use Excel;

class InventoryLogsController extends BaseController
{
    public function index(Request $request)
    {
        $queryBarcode = $request->input('queryBarcode');
        $querySKU = $request->input('querySKU');
        $queryType = $request->input('queryType');
        $queryDateRange = $request->input('queryDateRange');
        $exportExcel = $request->input('exportExcel', false);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $startDate = null;
        $endDate = null;

        $logsQuery = InventoryLog::with('commodity')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id', 'desc')
            ->hideAutoOperation()
            ->whereHas('commodity', function ($query) use ($queryBarcode, $querySKU) {
                $query->where('user_id', Auth::user()->id);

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

            $logsQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($queryType == 'in') {
            $logsQuery->where('addQuantity', '>', 0);
        }

        if ($queryType == 'out') {
            $logsQuery->where('deduceQuantity', '>', 0);
        }

        if ($exportExcel) {
            return (new InventoryLogWriter($logsQuery->get(), Auth::user()->id . '出入库记录.csv'))->download();
        }

        $logs = $logsQuery->paginate(50);
        return view('home.inventory-logs.index', compact(
            'logs',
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
