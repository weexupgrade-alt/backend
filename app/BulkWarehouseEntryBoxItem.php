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

    public static function boot()
    {
        parent::boot();
        self::updating(function ($model) {
            // 监控几个字段，如果字段发生变化，清除对应的缓存
            $dirty = $model->getDirty();
            if (isset($dirty['real_count']) || isset($dirty['mounted_count']) || isset($dirty['count'])) {
                // 对应数据有变动， 开始拿取头程id
                $entryId = $model->box->entry_id;
                $cacheKey = vsprintf(WarehouseEntry::CACHE_KEY_WAREHOUSE_ENTRY_ATTRIBUTE, [
                    $entryId
                ]);
                $cacheKey = 'bulk_' . $cacheKey;
                // 看看具体是哪个值发生了变动
                if (isset($dirty['real_count'])) {
                    \Illuminate\Support\Facades\Cache::forget($cacheKey . 'total_item_real_count');
                }
                if (isset($dirty['mounted_count'])) {
                    \Illuminate\Support\Facades\Cache::forget($cacheKey . 'total_item_mounted_count');
                }
                if (isset($dirty['count'])) {
                    \Illuminate\Support\Facades\Cache::forget($cacheKey . 'total_item_count');
                }
            }
        });
    }
}
