<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseEntryBoxItem extends Model implements Auditable
{
    use HasSnowflakePrimary;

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

    public function entry()
    {
        return $this->hasOneThrough(WarehouseEntry::class, WarehouseEntryBox::class, 'id', 'id', 'box_id', 'entry_id');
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

    public function getIsFirstEntryAttribute()
    {
        return $this->commodity->isFirstEntry($this->entry->warehouse_id);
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
}
