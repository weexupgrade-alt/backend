<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Payment\PaymentService;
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
        'service_fee_rate',
        'service_fee_amount',
        'actual_deposit_amount',
        'current_exchange_rate',
        'payment_amount_currency'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pay($remark = null)
    {
        $amount = $this->actual_deposit_amount;
        if ($amount <= 0) {
            throw new LogicException("实际入账金额小于等于0，请检查");
        }
        if ($amount > $this->amount) {
            throw new LogicException("实际入账金额大于入账金额，请检查");
        }
        $this->user->addBalance(
            $amount,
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

    /**
     * 服务费费率。paypal为5%，其它为0
     * @return float|int
     */
    public function getServiceFeeRate()
    {
        //paypal为5%
        if ($this->payment == PaymentService::PAYPAY_NAME) {
            return 0.05;
        }
        return 0;
    }

    /**
     * @param float $amount 入账金额
     * @param float $serviceFeeRate 服务费费率。paypal为5%，其它为0
     * @return float
     */
    public function getServiceFeeAmount($amount, $serviceFeeRate)
    {
        return Helper::roundUp($amount * $serviceFeeRate, 2);
    }

    /**
     * 实际入账金额，为提交到用户面板的真实入账金额。=amount - amount * service_fee_rate
     * @param float $amount 入账金额
     * @param float $serviceFeeRate 服务费费率。paypal为5%，其它为0
     * @return float
     */
    public function getActualDepositAmount($amount, $serviceFeeRate)
    {
        return Helper::roundUp($amount - $this->getServiceFeeAmount($amount, $serviceFeeRate), 2);
    }
}
