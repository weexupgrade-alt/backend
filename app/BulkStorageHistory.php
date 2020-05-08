<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\BulkStorageHistoryManager;
use App\Services\Charge\IChargeable;
use Carbon\Carbon;

/**
 * App\BulkStorageHistory
 *
 * @property int $id
 * @property int $container_id
 * @property int $user_id
 * @property string $type
 * @property \Illuminate\Support\Carbon $held_at
 * @property \Illuminate\Support\Carbon|null $released_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $source
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \App\BulkWarehouseStorage $container
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereContainerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereHeldAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereReleasedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereSource($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkStorageHistory whereUserId($value)
 * @mixin \Eloquent
 */
class BulkStorageHistory extends Model implements Auditable
{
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
