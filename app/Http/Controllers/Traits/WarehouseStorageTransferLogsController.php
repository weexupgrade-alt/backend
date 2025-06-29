<?php

namespace App\Http\Controllers\Traits;

use App\Commodity;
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

        $query = $this->getResourceQuery()
            ->with(['commodity'])
            ->where('warehouse_id', $warehouseId);

        $query->when($userId, function ($query) use ($userId) {
            return $query->where('user_id', $userId);
        });
        $query->when($fromContainerId, function ($query) use ($fromContainerId) {
            return $query->where('from_container_id', $fromContainerId);
        });
        $query->when($toContainerId, function ($query) use ($toContainerId) {
            return $query->where('to_container_id', $toContainerId);
        });
        $query->when($barCodeOrSku, function ($query) use ($barCodeOrSku) {
            return $query->whereHas('commodity', function ($query) use ($barCodeOrSku) {
                return $query->where('barCode', $barCodeOrSku)->orWhere('SKU', $barCodeOrSku);
            });
        });
        $query->when($source, function ($query) use ($source) {
            if ($source == 'transfer') {
                return $query->where('source', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
            } else {
                return $query->where('source', '!=', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
            }
        });

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('created_at', [$from, $to]);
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
