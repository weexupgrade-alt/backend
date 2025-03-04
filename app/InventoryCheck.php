<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InventoryCheck
 *
 * @deprecated 已作废，inventory_checks表已删除
 * @property-read \App\AdminUser|null $adminUser
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class InventoryCheck extends Model implements Auditable
{
    use HasSnowflakePrimary;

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
