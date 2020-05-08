<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkWarehouseEntryBox
 *
 * @property int $id
 * @property string $boxId
 * @property int $entry_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\BulkWarehouseEntry $entry
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkWarehouseEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox whereBoxId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkWarehouseEntryBox whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class BulkWarehouseEntryBox extends WarehouseEntryBox implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    public function items()
    {
        return $this->hasMany(BulkWarehouseEntryBoxItem::class, 'box_id');
    }

    public function entry()
    {
        return $this->belongsTo(BulkWarehouseEntry::class, 'entry_id');
    }
}
