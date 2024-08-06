<?php

namespace App;

use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use Carbon\Carbon;
use App\Traits\HasSnowflakePrimary;
use App\Exceptions\LogicException;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property BulkWarehouseEntry $entry
 */
class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $appends = [
        // 'is_in_order'
    ];

    protected $table = 'v2_warehouse_entry_box_items';

    public static function boot()
    {
        parent::boot();
        self::observe(CreateDataTypeObserver::class);
        // 进行创建时，查看准备创建的业务内是否存在准备合并的产品
        self::observe(CommodityMergeBuCreatedObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id')->withTrashed();
    }

    public function box()
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class, 'box_id');
    }

    public function entry()
    {
        return $this->hasOneThrough(BulkWarehouseEntry::class, BulkWarehouseEntryBox::class, 'id', 'id', 'box_id', 'entry_id');
    }

    public function getIsInOrderAttribute()
    {
        return !!$this->box->order_id;
    }

    public function check($count, $unqualifiedCount = null)
    {
        $this->mounted_count += $count;

        // 非转运头程，因为不是按照箱子来清点的，会把实到数累加到某一个 box_itm 上，所以非转运头程无需校验
        if ($this->entry->is_transport && $this->mounted_count > $this->count) {
            throw new LogicException("实到数" . $this->mounted_count . "在此次上架后将超过计划上架数" . $this->count . ", 上架失败...");
        }

        //记录上架时间
        $this->put_on_at = Carbon::now();

        $this->save();

        $this->box->check();
    }
}
