<?php

namespace App;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseInventoryLog extends InventoryLog
{
    protected $table = 'warehouse_inventory_logs';

    protected $fillable = [
        'storage_area',
        'change_method',
        'before_quantity',
        'after_quantity',
        'add_quantity',
        'deduce_quantity',
        'container_id',
        'commodity_id',
        'remark',
        'total_quantity',
        'warehouse_id',
        'user_id',
        'request_id'
    ];

    protected $hidden = [
        'change_method'
    ];

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }
}
