<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\RobotTrait;
use App\Warehouse;

trait RobotCommonTrait
{
    public function checkWarehouseSupport()
    {
        // 如果包含仓库ID，检查该仓库是否可以使用机器人服务
        $warehouseId = request()->input('warehouseId') ?? request()->input('warehouse_id');
        if ($warehouseId) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::find($warehouseId);
            if (!$warehouse || !$warehouse->has_robot_service) { /** @phpstan-ignore-line */
                throw new LogicException(Helper::trans('robot-common.check-warehouse-support.warehouse-not-support'));
            }
        }
    }

    public function labelScanable($labelSn)
    {
        $scanable = config('robot_tote_label')['scanable'];
        return RobotTrait::configMatching($scanable, $labelSn);
    }
}
