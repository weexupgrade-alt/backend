<?php

namespace App;


use OwenIt\Auditing\Contracts\Auditable;

class WarehouseInventoryLog extends InventoryLog implements Auditable
{
    protected $table = 'warehouse_inventory_logs';
    use \OwenIt\Auditing\Auditable;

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
}
