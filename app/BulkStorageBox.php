<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBox extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    // public $cacheFor = 3600 * 24 * 7;
    protected static $flushCacheOnUpdate = true;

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
