<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\BulkStorageHistoryManager;
use App\Services\Charge\IChargeable;
use App\Services\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;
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

    public function isTransport()
    {
        return $this->type == BulkWarehouseStorage::TYPE_TRANSPORT_BOX || $this->type == BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK;
    }

    public function isFromCommodity()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY;
    }

    public function isFromReturn()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
    }

    public function isFromEntry()
    {
        return $this->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if ($this->chargeManager) {
            return $this->chargeManager;
        }

        if ($this->isFromReturn()) {
            $this->chargeManager = new ReturnBulkStorageHistoryManager($this);
        } else if ($this->isTransport()) {
            $this->chargeManager = new BulkTransportStorageHistoryManager($this);
        }

        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }

    public function getStorageBusySeasonAddtionChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->container->warehouse_id,
            UserPanelService::NAME_STORAGE_BUSY_SEASON_ADDTION,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getStorageChargeDiscount($path = null)
    {
        $name = $this->isTransport() ? UserPanelService::NAME_TRANSPORT_STORAGE : UserPanelService::NAME_STORAGE;
        $mode = $this->isTransport() ? UserPanelService::MODE_DEFAULT : UserPanelService::MODE_BY_CARGO;
        $path = $this->isTransport() ? $path : null;

        return $this->user->getDiscount(
            $this->container->warehouse_id,
            $name,
            UserPanelService::TYPE_BULK_COMMODITY,
            $mode,
            $path
        );
    }

    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
    }
}
