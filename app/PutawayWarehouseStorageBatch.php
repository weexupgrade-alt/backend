<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\PutawayWarehouseStorageBatch
 *
 * @property int $id
 * @property int $user_id 快照上架时的user id
 * @property int $warehouse_id 快照上架时的仓库 id
 * @property string $source 快照上架时的货物来源
 * @property int|null $source_id 来源的id
 * @property string $put_at 批次首次上架时间
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\User $user
 */
class PutawayWarehouseStorageBatch extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    //protected $table = 'warehouse_putaway_storage_batches';

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function getCommodityBatch($commodityId)
    {
        $result = PutawayWarehouseCommodityBatch::query()
            ->where('parent_batch_id', $this->id)
            ->where('commodity_id', $commodityId)
            ->first();
        if (!$result) {
            $result = null;
        }
        return $result;
    }


    public static function boot()
    {
        parent::boot();
        self::observe(UserDisableObserver::class);
    }
}
