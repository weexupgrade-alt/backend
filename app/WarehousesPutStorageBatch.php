<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesPutStorageBatch extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $table = 'v2_warehouse_putaway_storage_batches';

//    private $chargeManager = null;

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getCommodityBatch($commodityId)
    {
        $result = WarehousesPutCommodityBatch::query()
            ->where('parent_batch_id', $this->id)
            ->where('commodity_id', $commodityId)
            ->first();
        if (!$result) {
            $result = null;
        }
        return $result;
    }

    /*public function chargeableBoxItems()
    {
        $baseQuery = BulkStorageBoxItem::chargeableItemsQuery();
        $baseQuery->where('storage_batch_id', $this->id);
        return $baseQuery->get();
    }*/

//    public function chargeDetails()
//    {
//        return $this->morphMany(ChargeDetail::class, 'chargeable');
//    }

    public static function boot()
    {
        parent::boot();
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }
}
