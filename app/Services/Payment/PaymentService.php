<?php

namespace App\Services\Payment;

use App\AccountChargeOrder;
use App\Incrementer;
use Carbon\Carbon;

class PaymentService
{
    //唯一序列前缀名称。由于以前都是用joinpay前缀，为了防止上线当天冲突，所以全部使用此前缀
    const INCREMENTER_NAMESPACE = 'joinpay';
    //现有支付平台
    const JOINPAY_NAME = 'joinpay';
    const PAYPAY_NAME = 'paypay';

    //支付状态
    const PAY_STATE_UNPAID = "unpaid";
    const PAY_STATE_PAID = "paid";
    const PAY_STATE_PAID_FAILED = "paid_failed";

    private $payment;
    private $chargeOrderId;

    public function __construct($payment)
    {
        $this->payment = $payment;
    }

    /**
     * 按用户来生成充值唯一标识ID
     * @param int $userId
     * @return string
     */
    public function getChargeOrderId(int $userId): string
    {
        $today = date('ymd');
        $namespace = self::INCREMENTER_NAMESPACE . $userId . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
        $this->chargeOrderId = $today . $userId . $id;
        return $this->chargeOrderId;
    }

    /**
     * 生成一条未支付的支付充值记录
     * @param int $userId
     * @param float $amount
     * @param string $currency
     * @return AccountChargeOrder
     */
    public function saveUnpaidChargeData(int $userId, float $amount, string $currency)
    {
        $accountChargeOrder = new AccountChargeOrder([
            'pay_state' => self::PAY_STATE_UNPAID,
            'amount' => $amount,
            'currency' => $currency,
            'payment' => $this->payment,
            'user_id' => $userId,
            'charge_order_id' => $this->chargeOrderId,
            'charge_at' => Carbon::now(),
            'payment_id' => $this->chargeOrderId,
        ]);
        $accountChargeOrder->save();
        return $accountChargeOrder;
    }


    /**
     * 回调成功时调用同步充值成功和同步addBalance
     * @param string $chargeOrderId
     * @param string $paymentId
     * @param array $meta
     * @param string $payRemark
     * @return void
     * @throws \Throwable
     */
    public function callbackChargeSuccess(string $chargeOrderId, string $paymentId, array $meta, string $payRemark): void
    {
        \DB::transaction(function () use ($chargeOrderId, $paymentId, $meta, $payRemark) {
            $orderCharge = AccountChargeOrder::query()
                ->where('charge_order_id', $chargeOrderId)
                ->where('pay_state', self::PAY_STATE_UNPAID)
                ->lockForUpdate()
                ->first();
            if (!$orderCharge) {
                throw new \Exception("充值记录不存在或已支付成功");
            }

            $orderCharge->pay_state = self::PAY_STATE_PAID;
            $orderCharge->paid_at = Carbon::now();
            $orderCharge->exchange_rate = $orderCharge->getExchangeRate();
            $orderCharge->payment_id = $paymentId;
            $orderCharge->meta = $meta;
            $orderCharge->save();

            $orderCharge->pay($payRemark);
        });
    }

    /**
     * 充值失败标识充值记录失败
     * @param string $chargeOrderId
     * @param string $paymentId
     * @param array $meta
     * @return void
     * @throws \Throwable
     */
    public function callbackChargeFailed(string $chargeOrderId, string $paymentId, array $meta): void
    {
        \DB::transaction(function () use ($chargeOrderId, $paymentId, $meta) {
            $orderCharge = AccountChargeOrder::query()
                ->where('charge_order_id', $chargeOrderId)
                ->where('pay_state', self::PAY_STATE_UNPAID)
                ->lockForUpdate()
                ->first();
            if (!$orderCharge) {
                throw new \Exception("未支付状态的充值记录不存在");
            }

            $orderCharge->pay_state = self::PAY_STATE_PAID_FAILED;
            $orderCharge->payment_id = $paymentId;
            $orderCharge->meta = $meta;
            $orderCharge->save();
        });
    }
}
