<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\CommodityWarehouse
 *
 * @property int $id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $sorting_count
 * @property string|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity $commodity
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\CommodityWarehouse onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereSortingCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\CommodityWarehouse whereWarehouseId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\CommodityWarehouse withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\CommodityWarehouse withoutTrashed()
 * @mixin \Eloquent
 */
class CommodityWarehouse extends AppModel implements Auditable
{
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
