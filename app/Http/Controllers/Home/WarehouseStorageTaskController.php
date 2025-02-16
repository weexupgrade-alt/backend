<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Http\Controllers\Admin\BaseController;
use App\Http\Requests\Home\WarehouseStorageTaskController\IndexRequest;
use App\Models\WarehouseStorageTask;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class WarehouseStorageTaskController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $sourceType = $request->input('source_type', null);
        $status = $request->input('status', null);
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());
        $barCode = $request->input('barCode', null);
        $queryDateRange = $request->input('queryDateRange');

        $query = WarehouseStorageTask::query()
            ->where('user_id', \auth()->id()); // 只读取这个用户创建的任务
        if ($sourceType) {
            $bulkToCommoditySource = [
                WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
            ];
            if (in_array($sourceType, $bulkToCommoditySource)) {
                $query->whereIn('source_type', $bulkToCommoditySource);
            } else {
                $query->where('source_type', $sourceType);
            }
        }
        if ($status) {
            $query->where('status', $status);
        }
        if ($warehouseId) {
            $query->where('warehouse_id', $warehouseId);
        }
        if (in_array($sourceType, WarehouseStorageTask::putAwayCommoditySource())) {
            $query->with('bulkCommodity');
        } else {
            $query->with('commodity');
        }
        if ($barCode) {
            $query->where(function ($query) use ($sourceType, $barCode) {
                $query->whereHas('commodity', function ($query) use ($barCode) {
                    $query->where('barCode', 'like', "%$barCode%")->orWhere('SKU', 'like', "%$barCode%");
                })->orWhereHas('log', function ($query) use ($sourceType, $barCode) {
                    if (
                        in_array($sourceType, [
                            WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
                        ])
                    ) {
                        // 对于小转大、大转小 这种有 目标商品的，sku/barcode 还需要查询到目标商品，需要通过 log.meta.new_barCode 这一层关系去查询；
                        $commodities = Commodity::select('barCode')->where('barCode', 'like', "%$barCode%")
                            ->orWhere('SKU', 'like', "%$barCode%")->get();
                        $barcodes = $commodities->pluck('barCode')->toArray();
                        $query->whereIn(DB::raw("(meta->>'new_barCode')::text"), $barcodes);
                    }
                });
            });
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('created_at', [$from, $to]);
        }

        $pagination = $query->orderByDesc('id')->paginate(request('perPage', 20));
        /**
         * @psalm-suppress UndefinedInterfaceMethod
         * @phpstan-ignore-next-line
         */
        $pagination->append('target_barcode');

        /** @psalm-suppress UndefinedInterfaceMethod */
        $tasks = $pagination->getCollection();
        foreach ($tasks as $task) {
            $task['backlogs'] = $task->backLogs();
        }
        /** @psalm-suppress UndefinedInterfaceMethod */
        $pagination->setCollection($tasks);
        return $this->response($pagination);
    }
}
