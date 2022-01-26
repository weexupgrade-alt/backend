<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseEntryBox extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;
    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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
