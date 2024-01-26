<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    public const CACHE_STOCK_COUNT_NAME = 'cache-commodity-stock-count-hash';


    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'sorting_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }
}
