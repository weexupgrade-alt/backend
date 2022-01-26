<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class UserBill extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'user_id',
        'order_id',
        'amount',
        'remark',
        'status',
        'meta',
    ];

    public static function hasBill($userId)
    {
        $amount = self::where('user_id', $userId)
            ->where('status', 0)
            ->sum('amount');

        $user = User::find($userId);

        $creditPlusAmount = $user->credit + $user->balance;

        if ($creditPlusAmount >= $amount) {
            return false;
        }

        return true;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.user-statements.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
