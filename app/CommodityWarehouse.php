<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $total_mounted_count
 */
class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    public const CACHE_STOCK_COUNT_NAME = 'cache-commodity-stock-count-hash';


    protected $fillable = [
        'id',
        'commodity_id',
        'warehouse_id',
        'sorting_count',
        'total_mounted_count',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }
}
