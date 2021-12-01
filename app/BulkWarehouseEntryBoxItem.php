<?php

namespace App;

use Carbon\Carbon;
use LogicException;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;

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
        $this->entry_time = date("Y-m-d H:i:s");

        $this->save();

        $this->box->check();
    }

    /**
     * 计算库龄（已经上架了多少天，向上取整）
     * 如果不传时间，就按照当前时间来计算
     */
    public function entryDays($current_time = null)
    {
        if (!$current_time) {
            $current_time = date("Y-m-d H:i:s");
        }
        $seconds = Carbon::parse($this->entry_time)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }
}
