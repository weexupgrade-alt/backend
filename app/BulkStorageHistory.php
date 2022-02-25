<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\BulkStorageHistoryManager;
use App\Services\Charge\IChargeable;
use Carbon\Carbon;

class BulkStorageHistory extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;

    const FREE_DAYS = 31;

    private $chargeManager = null;

    protected $dates = ['held_at', 'released_at'];

    protected $fillable = [
        'container_id',
        'user_id',
        'type',
        'source',
        'held_at',
        'released_at',
        'last_executed_at',
        'last_paid_at',
        'next_paid_at',
    ];

    public function container()
    {
        return $this->belongsTo(BulkWarehouseStorage::class, 'container_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function isFree()
    {
        return Carbon::now()->diffInDays($this->held_at) <= static::FREE_DAYS;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new BulkStorageHistoryManager($this);
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }
}
