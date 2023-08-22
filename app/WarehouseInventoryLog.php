<?php

namespace App;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /**
     * 找到该商品的上一条出入库记录
     * @return WarehouseInventoryLog|BulkWarehouseInventoryLog|null
     */
    public function getPreviousRecord()
    {
        return self::where('commodity_id', $this->commodity_id)
            ->where('warehouse_id', $this->warehouse_id)
            ->where('id', '<', $this->id)
            ->latest('id')->first();
    }
}
