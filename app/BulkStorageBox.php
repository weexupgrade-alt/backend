<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkStorageBox
 *
 * @property int $id
 * @property int $container_id
 * @property string $tracking_no
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkWarehouseStorage $container
 * @property-read \App\ReturnPlanEntryBox $entryBox
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageBoxItem[] $items
 * @property-read int|null $items_count
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBox onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereTrackingNo($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageBox whereUpdatedAt($value)
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBox withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\BulkStorageBox withoutTrashed()
 * @mixin \Eloquent
 */
class BulkStorageBox extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = ['container_id', 'tracking_no'];

    public function items()
    {
        return $this->hasMany(BulkStorageBoxItem::class, 'box_id');
    }

    public function container()
    {
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id');
    }

    public function entryBox()
    {
        return $this->belongsTo(
            ReturnPlanEntryBox::class,
            'tracking_no',
            'trackingNumber'
        );
    }

    public function tryRelease()
    {
        $items_count = $this->items()->sum('mounted_count');

        if ($items_count <= 0) {
            $this->items()->delete();
            $this->delete();
        }
    }
}
