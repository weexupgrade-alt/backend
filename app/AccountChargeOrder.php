<?php

namespace App;

use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class AccountChargeOrder extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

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

    public function pay($remark = null)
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
