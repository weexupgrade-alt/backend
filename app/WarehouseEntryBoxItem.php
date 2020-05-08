<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseEntryBoxItem
 *
 * @property int $id
 * @property int $count
 * @property int $commodity_id
 * @property int $box_id
 * @property string|null $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $mounted_count
 * @property int $real_count
 * @property int $unqualified_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\WarehouseEntryBox $box
 * @property-read \App\Commodity $commodity
 * @property-read mixed $bar_code
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereMountedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereRealCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereUnqualifiedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBoxItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class WarehouseEntryBoxItem extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['commodity_id', 'count'];
    protected $appends = [
        'declareEnglishName',
        'declareChineseName',
        'SKU',
        'declareValue',
        'weight',
        'barCode',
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
