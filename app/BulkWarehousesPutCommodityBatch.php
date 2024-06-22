<?php

namespace App;

use App\Services\Charge\Manager\BulkPutCommodityBatchManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class BulkWarehousesPutCommodityBatch extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;
    use CurrencyStorage;

    protected $table = 'v2_warehouse_putaway_commodity_batches';

    private $chargeManager = null;

    public static function tryGenerate(BulkWarehousesPutStorageBatch $storageBatch, $commodityId)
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

    public function parentBatch()
    {
        return $this->belongsTo(BulkWarehousesPutStorageBatch::class, 'parent_batch_id');
    }

    public function commodity()
    {
        return $this->belongsTo(BulkCommodity::class, 'commodity_id');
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
        $baseQuery = BulkStorageBoxItem::chargeableItemsQuery();
        $baseQuery->where('storage_batch_id', $this->parent_batch_id);
        $baseQuery->where('commodity_id', $this->commodity_id);
        return $baseQuery->get();
    }

    /**
     * IChargeable implements
     * @throws
     **/
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new BulkPutCommodityBatchManager($this);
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
        static::addGlobalScope(new DataTypeScope());
    }
}
