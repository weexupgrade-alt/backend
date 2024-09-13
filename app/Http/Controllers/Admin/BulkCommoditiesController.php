<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkCommodityDiscardRecord;
use App\BulkOutboundOrder;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Http\Controllers\Traits\AdminCommoditiesController;
use App\InventoryLog;
use App\ModelLog;
use App\OldBulkWarehouseInventoryLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class BulkCommoditiesController extends BaseController
{
    use AdminCommoditiesController;

    protected function getResourceModelName()
    {
        return BulkCommodity::class;
    }

    protected function routeNameSpace()
    {
        return 'admin.bulk-commodities';
    }

    /**
     * @deprecated 大小包合并大宗出入库控制方法已被废弃
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     * @throws \Illuminate\Validation\ValidationException
     */
    public function storageRecords(Request $request)
    {
        $this->validate($request, [
            'queryUserId' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode');
        $changeMethod = $request->input('changeMethod');
        $queryType = $request->input('queryType');
        $containerId = $request->input('containerId');
        $queryUserId = $request->input('queryUserId');
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        $query = BulkWarehouseInventoryLog::query()
            ->whereIn('event', [
                InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                InventoryLog::EVENT_BULK_SCATTERED_CHANGE
            ])
            ->with('commodity')
            ->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $commodityQuery = BulkCommodity::query();
            if (count($multiSkuOrBarCode) > 1) {
                $commodityQuery->whereIn('barCode', $multiSkuOrBarCode)
                                ->orWhereIn('SKU', $multiSkuOrBarCode);
            } else {
                $multiSkuOrBarCode = array_pop($multiSkuOrBarCode);
                $commodityQuery->where('barCode', 'like', '%' . $multiSkuOrBarCode . '%')
                                ->orWhere('SKU', 'like', '%' . $multiSkuOrBarCode . '%');
            }
            $commodityIds = $commodityQuery->pluck('id')->toArray();
            $query->whereIn('commodity_id', $commodityIds);
        }

        if ($changeMethod) {
            if (in_array($changeMethod, array_column(BulkOutboundOrder::types(), 'type'))) {
                $query->where('order_type', $changeMethod);
            } else {
                $query->where('change_method', $changeMethod);
            }
        }

        if ($queryType == 'in') {
            $query->where('add_quantity', '>', 0);
        }

        if ($queryType == 'out') {
            $query->where('deduce_quantity', '>', 0);
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($queryUserId) {
            $query->where('user_id', $queryUserId);
        }

        if ($containerId) {
            // 储位编号转为储位id
            $queryContainer = BulkWarehouseStorage::query()
                ->where('warehouse_id', $warehouseId)
                ->where(function (Builder $query) use ($containerId) {
                    $query->where('container_id', $containerId)
                        ->orWhere('letter_container_id', $containerId);
                })
                ->first();
            $containerId = $queryContainer->id ?? null;
            if ($containerId) {
                $query->where('container_id', $containerId);
            }
        }

        $query->orderBy('id', 'desc');

        $logs = $query->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod  */
        $containerIds = $logs->pluck('container_id')->filter(function ($value) {
            // 过滤非 int 类型的记录
            return is_numeric($value);
        });

        // 批量查询储位
        $containers = BulkWarehouseStorage::query()
            ->whereIn('id', $containerIds)
            ->get();

        // 把 containers 变为以 id 为下标的数组
        $containers = collect($containers)->keyBy('id');

        /** @psalm-suppress UndefinedInterfaceMethod  */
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


        /** @psalm-suppress UndefinedInterfaceMethod  */
        $logs->setCollection($collect->values());

        return $this->response($logs);
    }

    public function discardRecords(Request $request)
    {
        $this->validate($request, [
            'user_id' => 'integer',
        ]);
        $multiSkuOrBarCode = $request->input('multiSkuOrBarCode', null);
        $userId = $request->input('user_id', null);
        $container = $request->input('container', null);
        $tracking = $request->input('tracking', null);
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', BulkCommodity::currentWarehouse());

        $query = BulkCommodityDiscardRecord::query()
            ->with('storageContainer')
            ->where('warehouse_id', $warehouseId);

        if ($multiSkuOrBarCode) {
            $multiSkuOrBarCode = explode(',', $multiSkuOrBarCode);
            $query->whereIn('barCode', $multiSkuOrBarCode);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        if ($container) {
            $query->whereHas('storageContainer', function (Builder $query) use ($container) {
                $query->where('container_id', $container)
                    ->orWhere('letter_container_id', $container);
            });
        }

        if ($tracking) {
            $query->where('tracking', $tracking);
        }

        /** @psalm-suppress UndefinedInterfaceMethod */
        $records = $query->orderBy('id', 'desc')->paginate(request('perPage', 20))->toArray();
        $data = $records['data'];

        // 把返回的 container 替换为 join_container_id
        $formatData = [];
        foreach ($data as $record) {
            $record['container'] = $record['storage_container']['join_container_id'] ?? $record['container'];
            unset($record['storage_container']);
            $formatData[] = $record;
        }
        $records['data'] = $formatData;

        return $this->response($records);
    }
}
