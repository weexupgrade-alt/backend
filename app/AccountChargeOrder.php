<?php

namespace App;

use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\AccountChargeOrder
 *
 * @property int $id
 * @property int $user_id
 * @property string $payment
 * @property string $pay_state
 * @property string|null $paid_at
 * @property float $amount
 * @property string $currency
 * @property string|null $exchange_rate
 * @property string $payment_id
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereCurrency($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereExchangeRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereMeta($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder wherePaidAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder wherePayState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder wherePayment($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder wherePaymentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AccountChargeOrder whereUserId($value)
 * @mixin \Eloquent
 */
class AccountChargeOrder extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $casts = [
        'meta' => 'array',
    ];

    protected $fillable = [
        'amount',
        'currency',
        'exchange_rate',
        'payment',
        'user_id',
        'payment_id',
        'meta',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pay()
    {
        if ($this->pay_state == 'paid') {
            throw new LogicException('order already paid');
        }

        $handleCharge = true;

        if ($this->payment != 'paypal') {
            $handleCharge = false;
        }

        $this->pay_state = 'paid';
        $this->paid_at = Carbon::now();
        $this->exchange_rate = $this->getExchangeRate();
        $this->user->addBalance(
            $this->amountInUSD($handleCharge),
            $this->payment
        );
        $this->save();
    }

    public function amountInUSD($handleCharge = true)
    {
        if ($handleCharge) {
            return $this->amount * $this->getExchangeRate() * 0.95;
        } else {
            return $this->amount * $this->getExchangeRate();
        }
    }

    public function getExchangeRate()
    {
        $currency = $this->currency;

        if ($currency == 'USD') {
            return 1;
        }

        return $currency;
    }
}
