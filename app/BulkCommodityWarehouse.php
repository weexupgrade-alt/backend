<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BulkCommodityWarehouse extends AppModel implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 24 * 7;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'storage_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class);
    }
}
