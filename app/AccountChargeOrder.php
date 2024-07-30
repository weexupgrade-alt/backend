<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property string $pay_state
 */
class AccountChargeOrder extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $casts = [
        'meta' => 'array',
    ];

    protected $fillable = [
        'amount',
        'req_payment_amount',
        'currency',
        'exchange_rate',
        'payment',
        'user_id',
        'payment_id',
        'meta',
        'charge_order_id',
        'charge_at',
        'sub_payment_name',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pay($remark = null)
    {
        $handleCharge = true;
        if ($this->payment != 'paypal') {
            $handleCharge = false;
        }
        $this->user->addBalance(
            $this->amountInUSD($handleCharge),
            $remark ?: $this->payment,
            $this->currency,
            true,
            null,
            null,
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

        if (in_array($currency, Warehouse::getCurrencyList())) {
            return 1;
        }

        return $currency;
    }
}
