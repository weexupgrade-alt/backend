<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class CommodityWarehouse extends AppModel implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 24 * 7;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    const CACHE_STOCK_COUNT_SKIP_NAME = 'cache-commodity-stock-count-skip';
    const CACHE_STOCK_COUNT_NAME = 'cache-commodity-stock-count-hash';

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
