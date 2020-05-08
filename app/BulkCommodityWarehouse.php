<?php

namespace App;

use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkCommodityWarehouse
 *
 * @property int $id
 * @property int $commodity_id
 * @property int $warehouse_id
 * @property int $storage_count
 * @property string|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkCommodity $commodity
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkCommodityWarehouse onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereStorageCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityWarehouse whereWarehouseId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\BulkCommodityWarehouse withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkCommodityWarehouse withoutTrashed()
 * @mixin \Eloquent
 */
class BulkCommodityWarehouse extends AppModel implements Auditable
{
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
