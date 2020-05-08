<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkStorageBoxItem
 *
 * @property int $id
 * @property int $commodity_id
 * @property string $commodity_type
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $box_id
 * @property int $mounted_count
 * @property string|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkStorageBox $box
 * @property-read \App\BulkCommodity $commodity
 * @property-read mixed $container_id
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBoxItem onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereCommodityType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereMountedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBoxItem whereUpdatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBoxItem withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBoxItem withoutTrashed()
 * @mixin \Eloquent
 */
class BulkStorageBoxItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'commodity_id',
        'count',
        'mounted_count',
        'tracking_id',
        'commodity_type',
    ];

    public function box()
    {
        return $this->belongsTo(BulkStorageBox::class, 'box_id');
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function currentContainer()
    {
        if (!$this->box || !$this->box->container) {
            return null;
        }
        return $this->box->container->currentHistory;
    }

    public function getContainerIdAttribute()
    {
        if (!$this->box) {
            return null;
        }

        return $this->box->container->container_id;
    }
}
