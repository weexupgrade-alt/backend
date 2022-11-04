<?php

namespace App;


class InventoryLogCopy extends InventoryLog
{
    protected $table = 'inventory_logs_copy';

    protected $fillable = [
        'storage_area',
        'changeMethod',
        'beforeQuantity',
        'afterQuantity',
        'addQuantity',
        'deduceQuantity',
        'containerId',
        'commodityId',
        'remark',
        'total_quantity',
        'warehouse_id',
        'user_id',
        'request_id'
    ];
}
