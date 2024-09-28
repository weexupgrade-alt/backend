<?php

namespace App;

use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $total_mounted_count
 */
class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'v2_commodity_warehouses';

    public const CACHE_STOCK_COUNT_NAME = 'cache-commodity-stock-count-hash';

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'sorting_count',
        'data_type',
        'total_mounted_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public static function boot(): void
    {
        parent::boot();
        // 注册观察者用来处理 创建数据时候的 data_type
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted(): void
    {
//        static::addGlobalScope(new DataTypeScope());
    }
}
