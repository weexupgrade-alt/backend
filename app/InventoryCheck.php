<?php

namespace App;

use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class InventoryCheck extends Model implements Auditable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;
    public $cacheFor = 3600 * 6;
    protected static $flushCacheOnUpdate = true;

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
