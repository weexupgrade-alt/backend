<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserBill
 *
 * @property int $id
 * @property int $user_id
 * @property int $order_id
 * @property string $remark
 * @property string $amount
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property mixed|null $meta
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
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

    /** @deprecated */
    public function hasFullDataAccess($currentWarehouse = null)
    {
        \App\Helper::deprecatedLog('\App\UserBill::hasFullDataAccess');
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
