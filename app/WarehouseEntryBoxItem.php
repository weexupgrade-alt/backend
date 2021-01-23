<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseEntryBoxItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    public $cacheFor = 3600 * 12;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;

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

    public function mounted()
    {
        return $this->mounted_count > 0;
    }
}
