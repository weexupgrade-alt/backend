<?php

namespace App;

use Carbon\Carbon;
use App\Traits\HasSnowflakePrimary;
use App\Exceptions\LogicException;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $appends = [
        // 'is_in_order'
    ];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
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

        if ($this->mounted_count > $this->count) {
            throw new LogicException("实到数" . $this->mounted_count . "在此次上架后将超过计划上架数" . $this->count . ", 上架失败...");
        }

        //记录上架时间
        $this->put_on_at = Carbon::now();

        $this->save();

        $this->box->check();
    }
}
