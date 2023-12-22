<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseEntryBoxItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = ['commodity_id', 'is_imported_in_order', 'count'];
    protected $appends = [
        // 'declareEnglishName',
        // 'declareChineseName',
        // 'SKU',
        // 'declareValue',
        // 'weight',
        // 'barCode',
    ];

    public function commodity()
    {
        return $this->belongsTo(Commodity::class);
    }

    public function box()
    {
        return $this->belongsTo(WarehouseEntryBox::class, 'box_id');
    }

    public function getBarCodeAttribute()
    {
        return $this->commodity ? $this->commodity->barCode : '';
    }

    public function getDeclareEnglishNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareEnglishName : '';
    }

    public function getDeclareChineseNameAttribute()
    {
        return $this->commodity ? $this->commodity->declareChineseName : '';
    }

    public function getDeclareValueAttribute()
    {
        return $this->commodity ? $this->commodity->declareValue : '';
    }

    public function getWeightAttribute()
    {
        return $this->commodity ? $this->commodity->weight : '';
    }

    public function getSKUAttribute()
    {
        return $this->commodity ? $this->commodity->SKU : '';
    }

    public function getIsInOrderAttribute()
    {
        return false;
    }

    public function mounted()
    {
        return $this->mounted_count > 0;
    }

    public function check($count, $unqualifiedCount = null)
    {
        if ($unqualifiedCount) {
            $this->unqualified_count += $unqualifiedCount;
        }

        $this->real_count += $count;

        if ($this->real_count > $this->count) {
            // throw new LogicException("实到数" . $this->real_count . "在此次上架后将超过计划上架数" . $this->count . ", 上架失败...");
        }

        $this->save();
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
