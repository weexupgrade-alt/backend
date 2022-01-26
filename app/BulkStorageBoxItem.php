<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBoxItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;
    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    protected $fillable = [
        'commodity_id',
        'count',
        'mounted_count',
        'tracking_id',
        'commodity_type',
    ];

    public function box()
    {
        return $this->belongsTo(BulkStorageBox::class, 'box_id');
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
    }

    public function currentContainer()
    {
        if (!$this->box || !$this->box->container) {
            return null;
        }
        return $this->box->container->currentHistory;
    }

    public function getContainerIdAttribute()
    {
        if (!$this->box) {
            return null;
        }

        return $this->box->container->container_id;
    }
}
