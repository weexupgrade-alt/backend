<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @deprecated
 * @property Commodity $commodity
 */
class BulkCommodityWarehouseDeprecated extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'commodity_warehouses';

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'total_mounted_count',
        'sorting_count',
        'data_type',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public static function boot()
    {
        parent::boot();

        self::observe(CreateDataTypeObserver::class);

        self::updated(function (CommodityWarehouse $model) {
            if ($model->total_mounted_count > $model->getOriginal('total_mounted_count')) {
                Helper::writeLog('inventory', 'dispatch by CommodityWarehouse update:' . $model->id . '|' . $model->commodity_id);
                BusinessEventsInventory::availableIncreaseEvent(
                    $model->commodity->user_id,
                    $model->warehouse_id,
                    $model->commodity_id );
            }
        });
    }

    protected static function booted(): void
    {
//        static::addGlobalScope(new DataTypeScope());
    }
}
