<?php

namespace App\Http\Controllers\Admin;

use App\Commodity;
use App\Http\Requests\Admin\InventoryLogsController\IndexRequest;
use App\OldWarehouseInventoryLog;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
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
            // 储位编号转为储位id
            $queryContainer = WarehousesStorage::query()
                ->where(function (Builder $query) use ($containerId) {
                    $query->where('container_id', $containerId)
                        ->orWhere('letter_container_id', $containerId);
                })
                ->first();
            $containerId = $queryContainer->id ?? null;
            if ($containerId) {
                $logsQuery->where('container_id', $containerId);
            }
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

        /** @psalm-suppress UndefinedInterfaceMethod  */
        $collect = $logs->getCollection()->transform(function ($log) {
            // 将返回的 container 内容替换为 join_container_id
            $rawContainer = $log->rawContainer();
            $log->container = $rawContainer ?? $log->container;
            $log->container_id = $rawContainer ?? $log->container;

            return $log;
        });

        /** @psalm-suppress UndefinedInterfaceMethod  */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }
}
