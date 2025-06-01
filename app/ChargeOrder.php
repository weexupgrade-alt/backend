<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Business\Payment\PaymentService;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeOrder
 *
 * @property string $pay_state
 * @property User $user
 * @property int $id
 * @property int $user_id
 * @property string $payment
 * @property string|null $paid_at
 * @property string $amount
 * @property string $currency
 * @property string $payment_id
 * @property array|null $meta
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string $charge_order_id 系统生成唯一充值标识ID
 * @property string|null $charge_at 发起充值时间
 * @property string|null $sub_payment_name 支付平台对应支付子产品名称
 * @property string|float|null $req_payment_amount 提交给支付平台的充值金额，方便对账
 * @property string|float $service_fee_rate 服务费费率
 * @property string|float $service_fee_amount 服务费金额
 * @property string|float $actual_deposit_amount 服务费金额
 * @property string|float $current_exchange_rate 入账金额到支付金额转换汇率
 * @property string|null $payment_amount_currency 充值支付金额提交给支付平台对应币种（汇聚为人民币）
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class ChargeOrder extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pay($remark = null)
    {
        $amount = $this->actual_deposit_amount;
        if ($amount <= 0) {
            throw new LogicException(Helper::trans('charge-order.pay.amount-less-than-zero'));
        }
        if ($amount > $this->amount) {
            throw new LogicException(Helper::trans('charge-order.pay.amount-greater-than-deposit'));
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
     */
    public function getActualDepositAmount($amount, $serviceFeeRate)
    {
        return bcsub($amount, $this->getServiceFeeAmount($amount, $serviceFeeRate), 2);
    }
}
