<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Traits\WarehouseStorageTransferLogsController\IndexRequest;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use Carbon\Carbon;

trait WarehouseStorageTransferLogsController
{
    use ControllerHelpers;
    use ResponseJSON;

    public function index(IndexRequest $request)
    {
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');
        // 来源储位编号
        $fromContainerId = $request->input('fromContainerId');
        // 目标储位编号
        $toContainerId = $request->input('toContainerId');
        // 产品barCode 或者SKU
        $barCodeOrSku = $request->input('barcodeOrSku');
        $userId = $request->input('userId');
        $source = $request->input('source');
        $removeTime = false;
        $fromDate = Carbon::now()->subMonths(3)->startOfDay();
        $toDate = Carbon::now()->endOfDay();

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $fromDate = Carbon::parse($startDate)->startOfDay();
            $toDate = Carbon::parse($endDate)->endOfDay();
            if ($fromDate->copy()->endOfDay()->diffInMonths($toDate) > 3) {
                throw new LogicException(Helper::trans('warehouse-entries.index.time-range-exceeded'));
            }
        }

        $query = $this->getResourceQuery()
            ->with(['commodity'])
            ->where('warehouse_id', $warehouseId);

        $query->when($userId, function ($query) use ($userId) {
            return $query->where('user_id', $userId);
        });
        if ($fromContainerId) {
            $removeTime = true;
            $query->where('from_container_id', $fromContainerId);
        }
        if ($toContainerId) {
            $removeTime = true;
            $query->where('to_container_id', $toContainerId);
        }
        if ($barCodeOrSku) {
            $removeTime = true;
            $query->whereHas('commodity', function ($query) use ($barCodeOrSku) {
                return $query->where('barCode', $barCodeOrSku)->orWhere('SKU', $barCodeOrSku);
            });
        }
        $query->when($source, function ($query) use ($source) {
            if ($source == 'transfer') {
                return $query->where('source', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
            } else {
                return $query->where('source', '!=', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
            }
        });

        if (!$removeTime) {
            $query->whereBetween('created_at', [$fromDate, $toDate]);
        }

        $response = $query->orderByDesc('created_at')
            ->paginate(request('perPage', 20));

        return $this->response(['data' => $response]);
    }

    protected function getResourceQuery()
    {
        return $this->getResourceModel()->query()->where('user_id', auth()->id());
    }

    protected function getResourceModelName()
    {
        return WarehouseStorageTransferLogs::class;
    }

    protected function routeNameSpace()
    {
        return 'home.warehouse-storage-transfer-logs';
    }
}
