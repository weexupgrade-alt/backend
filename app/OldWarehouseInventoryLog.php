<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;

/**
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property string $request_id
 * @property string $remark
 */
class OldWarehouseInventoryLog extends WarehouseInventoryLog
{
    protected $table = 'warehouse_inventory_logs';

    protected static function booted(): void
    {
        // 禁用 data_type 追加查询
        static::withoutGlobalScopes([
            new DataTypeScope()
        ])->get();
    }
}
