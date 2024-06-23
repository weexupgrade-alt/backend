<?php

namespace App\Http\Controllers\Home;

use App\BulkCommodity;
use App\Commodity;
use App\Http\Controllers\Admin\BaseController;
use App\Models\WarehouseStorageTask;
use Illuminate\Support\Facades\DB;

class WarehouseStorageTaskController extends BaseController
{
    public function index()
    {
        $sourceType = request('source_type', null);
        $status = request('status', null);
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
        $barCode = request('barCode', null);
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
                })->orWhereHas('bulkCommodity', function ($query) use ($sourceType, $barCode) {
                    $commodities = Commodity::select("SKU")->where('barCode', 'like', "%$barCode%")->get();
                    $query->where('barCode', 'like', "%$barCode%")->orWhere('SKU', 'like', "%$barCode%");
                    if (
                        in_array($sourceType, [
                        WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE,
                        WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                        ])
                    ) {
                        // 下面这个orWhere, 是为了能查到大转小时，通过小包的 barcode 来查；
                        // 也就是先通过 barcode 查到小包商品，再看哪些任务的大宗商品的sku是与小包商品的sku相同的
                        $query->orWhereIn('SKU', $commodities->pluck('SKU')->toArray());
                    }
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
                        $bulkCommodities = BulkCommodity::select('barCode')->where('barCode', 'like', "%$barCode%")
                            ->orWhere('SKU', 'like', "%$barCode%")->get();
                        $barcodes = array_merge($commodities->pluck('barCode')->toArray(), $bulkCommodities->pluck('barCode')->toArray());
                        $query->whereIn(DB::raw("(meta->>'new_barCode')::text"), $barcodes);
                    }
                });
            });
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
