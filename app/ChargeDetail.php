<?php

namespace App;

use App\Services\Charge\ChargeItem;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property numeric $chargeable_id
 * @property string $chargeable_type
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
