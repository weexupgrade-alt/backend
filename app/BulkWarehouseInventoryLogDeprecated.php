<?php

namespace App;

/**
 * @deprecated
 * @property array<string,mixed> $meta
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
 * @property Commodity $commodity|null
 * @deprecated 需要作废
 */
class BulkWarehouseInventoryLogDeprecated extends WarehouseInventoryLog
{
    protected $table = 'warehouse_inventory_logs';

    public function logable()
    {
        return $this->morphTo();
    }
}
