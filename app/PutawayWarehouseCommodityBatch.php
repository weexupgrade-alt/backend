<?php

namespace App;

use App\Services\Charge\Manager\PutCommodityBatchManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\PutawayWarehouseCommodityBatch
 * @property Commodity|null $commodity
 */
class PutawayWarehouseCommodityBatch extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;
    use CurrencyStorage;

    //protected $table = 'warehouse_putaway_commodity_batches';

    protected $chargeManager = null;

    public static function tryGenerate(PutawayWarehouseStorageBatch $storageBatch, $commodityId)
    {
        $existed = static::query()
            ->where('parent_batch_id', $storageBatch->id)
            ->where('commodity_id', $commodityId)
            ->first();
        if ($existed) {
            return false;
        }

        $new = new static();
        $new->parent_batch_id = $storageBatch->id;
        $new->commodity_id = $commodityId;
        $new->save();
        return $new;
    }

    /**
     * 这里返回的是原始的折扣设置，后续会根据实际情况进行计算
     */
    public function getRawStorageChargeDiscount()
    {
        $service = app('user_panel');
        return $service->getDiscount(
            $this->commodity->user_id,
            $this->parentBatch->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_STORAGE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_CARGO,
        );
    }

    public function parentBatch()
    {
        return $this->belongsTo(PutawayWarehouseStorageBatch::class, 'parent_batch_id');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function getUserIdAttribute()
    {
        return $this->parentBatch->user_id;
    }

    public function chargeableBoxItems()
    {
        $baseQuery = WarehouseStorageBoxCommodity::chargeableItemsQuery();
        $baseQuery->where('storage_batch_id', $this->parent_batch_id);
        $baseQuery->where('commodity_id', $this->commodity_id);
        return $baseQuery->get();
    }


    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new PutCommodityBatchManager($this);
        }
        return $this->chargeManager;
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        self::observe(CreateDataTypeObserver::class);
    }

    protected static function booted()
    {
        //static::addGlobalScope(new DataTypeScope());
    }
}
