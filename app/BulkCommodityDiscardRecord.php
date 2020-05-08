<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkCommodityDiscardRecord
 *
 * @property int $id
 * @property string|null $entry_id
 * @property int|null $user_id
 * @property string|null $barCode
 * @property string|null $container
 * @property string|null $tracking
 * @property int|null $number
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereBarCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereContainer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereTracking($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodityDiscardRecord whereWarehouseId($value)
 * @mixin \Eloquent
 */
class BulkCommodityDiscardRecord extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'entry_id',
        'user_id',
        'barCode',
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
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
