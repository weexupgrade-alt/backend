<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserBill
 *
 * @property int $id
 * @property int $user_id
 * @property int $order_id
 * @property string $remark
 * @property float $amount
 * @property int $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property mixed|null $meta
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereOrderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserBill whereUserId($value)
 * @mixin \Eloquent
 */
class UserBill extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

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
