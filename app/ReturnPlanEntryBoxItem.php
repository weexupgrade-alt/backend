<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntryBoxItem
 *
 * @property int $id
 * @property int $count
 * @property int $commodity_id
 * @property int $box_id
 * @property int $mounted_count
 * @property string|null $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\ReturnPlanEntryBox $box
 * @property-read \App\BulkCommodity $commodity
 * @property-read mixed $bar_code
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereMountedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryBoxItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ReturnPlanEntryBoxItem extends WarehouseEntryBoxItem implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['commodity_id', 'count', 'box_id', 'mounted_count'];

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function box()
    {
        return $this->belongsTo(ReturnPlanEntryBox::class, 'box_id');
    }
}
