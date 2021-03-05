<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBox extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 12;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'container_id',
        'tracking_no',
        'boxId',
    ];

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
        return $this->belongsTo(ReturnPlanEntryBox::class, 'tracking_no', 'trackingNumber');
    }

    public function boxMap()
    {
        return $this->hasMany(BulkStorageBoxMap::class, 'bulk_storage_box_id');
    }

    // 根据特殊格式的tracking（bulk_warehouse_entry-BA810842011100001）查找大宗入库单
    public function entry()
    {
        if (starts_with($this->tracking_no, 'bulk_warehouse_entry')) {
            $entryList = explode(BulkWarehouseBox::joinKey(), $this->tracking_no);
            $entryId = $entryList[1];

            if (starts_with($entryId, BulkWarehouseEntry::orderIdPrefix())) {
                return BulkWarehouseEntry::where('entryId', $entryId)->first();
            }
        }

        return null;
    }

    public function tryRelease()
    {
        if ($this->items()->sum('mounted_count') > 0) {
            return;
        }

        $this->dumpOut();
    }

    public function dumpOut()
    {
        $this->items()->delete();
        $this->delete();
    }
}
