<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    const CACHE_STOCK_COUNT_SKIP_NAME = 'cache-commodity-stock-count-skip';
    const CACHE_STOCK_COUNT_NAME = 'cache-commodity-stock-count-hash';
    const CACHE_STOCK_LATEST_TIME = 'cache-commodity-stock-latest-time'; //上次缓存的时间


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
