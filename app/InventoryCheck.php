<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InventoryCheck
 *
 * @property int $id
 * @property string $check_id
 * @property array $items
 * @property string|null $remark
 * @property int $admin_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\AdminUser $adminUser
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereAdminUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereCheckId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereItems($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\InventoryCheck whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class InventoryCheck extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'items' => 'json',
    ];

    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class);
    }

    public static function calcCheckId()
    {
        $today = date('ymd');
        $key = $today . 'inventory-check';

        $entryId = 1;

        if (Cache::has($key)) {
            $oldEntryId = Cache::get($key);
            $entryId = intval($oldEntryId) + 1;
        }

        $entryId = str_pad($entryId, 4, '0', STR_PAD_LEFT);

        $expiresAt = Carbon::now()->addDays(2);

        Cache::put($key, $entryId, $expiresAt);

        return 'P' . $today . $entryId;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->check_id = static::calcCheckId();
        });
    }
}
