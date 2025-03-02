<?php

namespace App;

use App\Observers\UserDisableObserver;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkCommodityDiscardRecord
 *
 * @deprecated 已作废，bulk_commodity_discard_records表已删除
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class BulkCommodityDiscardRecord extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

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
        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
        return 'DES' . $userId . $today . $id;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-commodities.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        \App\Helper::deprecatedLog('BulkCommodityDiscardRecord');
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);
    }
}
