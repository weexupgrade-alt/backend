<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\CommodityDiscardRecord
 *
 * @property int $id
 * @property string|null $entry_id
 * @property int|null $user_id
 * @property int|null $warehouse_id
 * @property string|null $barCode
 * @property string|null $container
 * @property string|null $tracking
 * @property int|null $number
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $container_id 储位id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\WarehouseStorage|null $storageContainer
 */
class CommodityDiscardRecord extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'entry_id',
        'user_id',
        'barCode',
        'container_id',
        'container',
        'tracking',
        'number',
        'warehouse_id',
    ];

    public static function createEntryId($userId)
    {
        $today = date('ymd');
        $namespace = 'DES' . $userId . $today;
        $padLength = Incrementer::padLength(4);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);
        return 'DES' . $userId . $today . $id;
    }

    /** @deprecated */
    public function hasFullDataAccess($currentWarehouse = null)
    {
        \App\Helper::deprecatedLog('\App\CommodityDiscardRecord::hasFullDataAccess');
        return app('admin_permission_guard')->can(
            "admin.ommodities.full-access",
            $currentWarehouse
        );
    }

    public function storageContainer()
    {
        return $this->belongsTo(WarehouseStorage::class, 'container_id');
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);
    }
}
