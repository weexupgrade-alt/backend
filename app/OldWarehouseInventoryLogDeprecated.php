<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;

/**
 * @deprecated
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property string $request_id
 * @property string $remark
 */
class OldWarehouseInventoryLogDeprecated  extends WarehouseInventoryLog
{
    protected $table = 'v1_warehouse_inventory_logs';

    protected static function booted(): void
    {
        // 重写 覆盖
    }
}
