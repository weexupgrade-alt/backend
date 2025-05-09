<?php

namespace App;

use App\Services\Business\Charge\ChargeItem;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeDetail
 *
 * @property numeric $chargeable_id
 * @property string $chargeable_type
 * @property int $id
 * @property string $name
 * @property string $plan_amount
 * @property string|null $amount
 * @property \Illuminate\Support\Carbon $plan_paid_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property array|null $meta
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $charge_schedules_id 关联的扣费计划id
 * @property string $currency 多币种参数
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Model|\Eloquent $chargeable
 * @property-read \App\User $user
 */
class ChargeDetail extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'name',
        'plan_amount',
        'amount',
        'plan_paid_at',
        'paid_at',
        'meta',
        'user_id',
        'charge_schedules_id',
        'currency'
    ];
    protected $dates = ['plan_paid_at', 'paid_at'];

    protected $casts = [
        'meta' => 'array',
    ];

    public function chargeable()
    {
        return $this->morphTo();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function transformByChargeItem(ChargeItem $chargeItem, $userId, $paid = true)
    {
        $price = $chargeItem->price();
        $now = Carbon::now();

        $chargeDetail = [
            'name' => $chargeItem->name(),
            'plan_amount' => $price,
            'plan_paid_at' => $now,
            'meta' => $chargeItem->toArray(),
            'user_id' => $userId,
        ];

        if ($paid) {
            $chargeDetail['amount'] = $price;
            $chargeDetail['paid_at'] = $now;
        }

        return $chargeDetail;
    }
}
