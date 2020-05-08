<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkWarehouseEntryBoxItem
 *
 * @property int $id
 * @property int $count
 * @property int $commodity_id
 * @property int $box_id
 * @property int $mounted_count
 * @property string|null $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $real_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkWarehouseEntryBox $box
 * @property-read \App\BulkCommodity $commodity
 * @property-read mixed $bar_code
 * @property-read mixed $declare_chinese_name
 * @property-read mixed $declare_english_name
 * @property-read mixed $declare_value
 * @property-read mixed $s_k_u
 * @property-read mixed $weight
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereCommodityId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereMountedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereRealCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBoxItem whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class BulkWarehouseEntryBoxItem extends WarehouseEntryBoxItem implements
    Auditable
{
    use \OwenIt\Auditing\Auditable;

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function box()
    {
        return $this->belongsTo(BulkWarehouseEntryBox::class, 'box_id');
    }
}
