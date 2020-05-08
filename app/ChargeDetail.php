<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Services\Charge\ChargeItem;
use Carbon\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeDetail
 *
 * @property int $id
 * @property string $name
 * @property float $plan_amount
 * @property float|null $amount
 * @property \Illuminate\Support\Carbon $plan_paid_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property array|null $meta
 * @property int $user_id
 * @property int $chargeable_id
 * @property string $chargeable_type
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Model|\Eloquent $chargeable
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereChargeableId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereChargeableType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail wherePaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail wherePlanAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail wherePlanPaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ChargeDetail whereUserId($value)
 * @mixin \Eloquent
 */
class ChargeDetail extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $fillable = [
        'name',
        'plan_amount',
        'amount',
        'plan_paid_at',
        'paid_at',
        'meta',
        'user_id',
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

    public static function transformByChargeItem(
        ChargeItem $chargeItem,
        $userId,
        $paid = false
    ) {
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

    public static function charge(
        $userId,
        $chargeableId,
        $chargeableType,
        $msg = '',
        $meta = []
    ) {
        \DB::transaction(function () use (
            $userId,
            $chargeableId,
            $chargeableType,
            $msg,
            $meta
        ) {
            $details = self::where('user_id', $userId)
                ->where('chargeable_type', $chargeableType)
                ->where('chargeable_id', $chargeableId)
                ->get();

            $chargeable = null;
            $orderId = null;
            $user = null;
            $totalCharge = 0;

            foreach ($details as $detail) {
                if ($user == null) {
                    $user = $detail->user;
                }
                if ($chargeable == null) {
                    $chargeable = $detail->chargeable;
                    if (method_exists($chargeable, 'getOrderId')) {
                        $orderId = $chargeable->getOrderId();
                    }
                }

                $totalCharge += $detail->plan_amount;

                $detail->amount = $detail->plan_amount;
                $detail->paid_at = Carbon::now();
                $detail->save();
            }

            $user->deduceBalance($totalCharge, $msg, $orderId, $meta);
        });
    }
}
