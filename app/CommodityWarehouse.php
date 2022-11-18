<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\CommodityWarehouse
 *
 * @property int $id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $sorting_count
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\Commodity|null $commodity
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse newQuery()
 * @method static \Illuminate\Database\Query\Builder|CommodityWarehouse onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse query()
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereSortingCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|CommodityWarehouse whereWarehouseId($value)
 * @method static \Illuminate\Database\Query\Builder|CommodityWarehouse withTrashed()
 * @method static \Illuminate\Database\Query\Builder|CommodityWarehouse withoutTrashed()
 * @mixin \Eloquent
 */
class CommodityWarehouse extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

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
