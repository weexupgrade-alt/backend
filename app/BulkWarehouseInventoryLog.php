<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;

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
class BulkWarehouseInventoryLog extends ModelLog
{
    use HasSnowflakePrimary;

    protected $table = 'v2_warehouse_inventory_logs';

    protected $casts = [
        'meta' => 'array',
    ];

    public function logable()
    {
        return $this->morphTo();
    }

    public static function build($params)
    {
        $log = new self();

        foreach ($params as $key => $val) {
            $log->$key = $val;
        }
        return $log;
    }

    public function getTypeAttribute()
    {
        if (!isset($this->attributes['type'])) {
            return null;
        }

        if (in_array($this->attributes['type'], ['fba', 'vc', 've'])) {
            return strtoupper($this->attributes['type']);
        }

        if ($this->attributes['type'] == 'wayfair') {
            return 'Wayfair';
        }
        return $this->attributes['type'];
    }

    public function getBeforeQuantityAttribute()
    {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['before_quantity'];
    }

    public function getAfterQuantityAttribute()
    {
        if ($this->attributes['before_quantity'] == 0 && $this->attributes['after_quantity'] == 0) {
            return 'N/A';
        }
        return $this->attributes['after_quantity'];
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
            ->whereIn('event', [InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,InventoryLog::EVENT_BULK_SCATTERED_CHANGE])
            ->latest('id')->first();
    }

    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new DataTypeScope());
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }
}
