<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBoxItem[]|null $items
 * @package App
 */
class WarehouseEntryBox extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    use \OwenIt\Auditing\Auditable;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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
