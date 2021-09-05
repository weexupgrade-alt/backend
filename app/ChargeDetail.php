<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use App\Services\Charge\ChargeItem;
use App\Services\UserPanelService;
use Carbon\Carbon;
use OwenIt\Auditing\Contracts\Auditable;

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

    public static function transformByChargeItem(ChargeItem $chargeItem, $userId, $paid = false)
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

    public static function charge($userId, $chargeableId, $chargeableType, $msg = '', $meta = [])
    {
        \DB::transaction(function () use ($userId, $chargeableId, $chargeableType, $msg, $meta) {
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

    public static function boot()
    {
        self::created(function ($model) {
            $panel = new UserPanelService();
            $panel->createChargeDetail($model);
        });
    }
}
