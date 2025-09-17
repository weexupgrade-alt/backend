<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Traits\HybridPickingTrait;
use App\Warehouse;

trait HybridPickingCommonTrait
{
    public function checkWarehouseSupport()
    {
        // 如果包含仓库ID，检查该仓库是否可以使用混合拣货服务
        $warehouseId = request()->input('warehouseId') ?? request()->input('warehouse_id');
        if ($warehouseId) {
            /** @var Warehouse $warehouse */
            $warehouse = Warehouse::find($warehouseId);
            if (!$warehouse || !$warehouse->has_hybrid_picking) { /** @phpstan-ignore-line */
                // @codingStandardsIgnoreLine
                throw new LogicException("该仓库不支持混合拣货服务");
            }
        }
    }

    public function labelScanable($labelSn)
    {
        // 混合拣货服务与机器人共用料箱配置
        $scanable = config('hybrid_tote')['scanable'];
        /** @psalm-suppress UndefinedClass */
        return HybridPickingTrait::configMatching($scanable, $labelSn);
    }
}
