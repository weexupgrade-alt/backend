<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\Http\Controllers\Admin\BaseController;
use App\Models\WarehouseStorageTask;

class WarehouseStorageTaskController extends BaseController
{
    public function index()
    {
        $sourceType = request('source_type', null);
        $status = request('status', null);
        $warehouseId = request('warehouseId', Commodity::currentWarehouse());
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
        if (in_array($sourceType, WarehouseStorageTask::putAwaySource())) {
            $query->with('bulkCommodity');
        } else {
            $query->with('commodity');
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
