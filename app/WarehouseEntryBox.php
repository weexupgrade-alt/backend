<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseEntryBox
 *
 * @property int $id
 * @property string $boxId
 * @property int $entry_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\WarehouseEntry $entry
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\WarehouseEntryBox whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class WarehouseEntryBox extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = ['boxId'];

    public function items()
    {
        return $this->hasMany(WarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(WarehouseEntry::class, 'entry_id');
    }
}
