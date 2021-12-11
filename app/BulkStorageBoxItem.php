<?php

namespace App;

use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BulkStorageBoxItem extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;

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
        'put_on_at'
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

    /**
     * 计算库龄（已经上架了多少天，向上取整， 满 24 小时算一天，不足一天算一天 ）
     * 如果不传时间，就按照当前时间来计算
     */
    public function putOnDays($current_time = null)
    {
        if ($this->put_on_at == null) {
            throw  new LogicException("没有上架时间");
        }
        if (!$current_time) {
            $current_time = Carbon::now();
        }
        $seconds = Carbon::parse($this->put_on_at)->diffInSeconds($current_time, true);
        return ceil($seconds / 86400);
    }
}
