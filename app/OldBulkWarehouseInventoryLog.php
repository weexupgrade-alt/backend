<?php

namespace App;

use App\Services\DataType\Scopes\DataTypeScope;

/**
 * @property array $meta
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $add_quantity
 * @property int $deduce_quantity
 * @property int $before_quantity
 * @property int $after_quantity
 * @property int $entry_id
 * @property int $order_id
 * @property string $order_no
 * @property string $entry_no
 * @property string $request_id
 */
class OldBulkWarehouseInventoryLog extends BulkWarehouseInventoryLog
{
    protected $table = 'bulk_warehouse_inventory_logs';

    protected static function booted(): void
    {
        // 禁用 data_type 追加查询
        static::withoutGlobalScopes([
            new DataTypeScope()
        ])->get();
    }
}
