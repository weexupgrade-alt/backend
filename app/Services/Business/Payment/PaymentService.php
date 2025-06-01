<?php

namespace App\Services\Business\Payment;

use App\ChargeOrder;
use App\Helper;
use App\Incrementer;
use App\Services\External\Payment\JoinPaySDK\exceptions\ExistPaidException;
use Carbon\Carbon;

class PaymentService
{
    //唯一序列前缀名称。由于以前都是用joinpay前缀，为了防止上线当天冲突，所以全部使用此前缀
    const INCREMENTER_NAMESPACE = 'joinpay';
    //现有支付平台
    const JOINPAY_NAME = 'joinpay';
    const PAYPAY_NAME = 'paypay';

    //汇聚平台支付方式
    const JOINPAY_SUB_PAYMENT_BANK = 'bank';          //网银支付
    const JOINPAY_SUB_PAYMENT_WECHAT = 'wechat';      //微信支付
    const JOINPAY_SUB_PAYMENT_ALIPAY = 'alipay';      //支付宝支付

    //支付状态
    const PAY_STATE_UNPAID = "unpaid";
    const PAY_STATE_PAID = "paid";
    const PAY_STATE_PAID_FAILED = "paid_failed";

    private $payment;
    private string|null $subPaymentName;
    private $chargeOrderId;

    private string|null $chargeAt;
    private float|null $reqPaymentAmount;
    private float $currentExchangeRate = 0;
    private string|null $paymentAmountCurrency = null;

    public function __construct($payment, $subPaymentName = null)
    {
        $this->payment = $payment;
        $this->subPaymentName = $subPaymentName;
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
        $padLength = Incrementer::padLength(4);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);
        $this->chargeOrderId = $today . $userId . $id;
        return $this->chargeOrderId;
    }

    /**
     * 生成一条未支付的支付充值记录
     * @param int $userId
     * @param float $amount
     * @param string $currency
     * @return ChargeOrder
     */
    public function saveUnpaidChargeData(int $userId, float $amount, string $currency)
    {
        $accountChargeOrder = new ChargeOrder([
            'pay_state' => self::PAY_STATE_UNPAID,                      //支付状态,unpaid未支付，paid已支付，paid_failed支付失败
            'amount' => $amount,                                        //入账金额
            'req_payment_amount' => $this->reqPaymentAmount ?? null,    //提交给支付平台支付的金额（汇聚提交为人民币）
            'currency' => $currency,                                    //入账币种
            'payment' => $this->payment,                                //支付平台标识
            'sub_payment_name' => $this->subPaymentName,                //支付平台对应支付子产品名称，bank银行支付，wechat微信支付, alipay支付宝支付
            'user_id' => $userId,                                       //用户ID
            'charge_order_id' => $this->chargeOrderId,                  //系统充值唯一ID
            'charge_at' => $this->chargeAt ?? Carbon::now(),            //发起支付时间
            'payment_id' => $this->chargeOrderId,                       //支付平台充值唯一ID
            'current_exchange_rate' => $this->currentExchangeRate,      //入账金额到支付金额转换汇率
            'payment_amount_currency' => $this->paymentAmountCurrency,  //充值支付金额提交给支付平台对应币种（汇聚为人民币）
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
            $orderCharge = ChargeOrder::query()
                ->where('charge_order_id', $chargeOrderId)
                ->where('pay_state', self::PAY_STATE_UNPAID)
                ->lockForUpdate()
                ->first();
            if (!$orderCharge) {
                //判断是否已存在已完成的订单，包括已支付成功和已失败
                $orderExists = ChargeOrder::query()
                    ->where('charge_order_id', $chargeOrderId)
                    ->whereIn('pay_state', [self::PAY_STATE_PAID, self::PAY_STATE_PAID_FAILED])->first();
                if ($orderExists) {
                    $payStatus = Helper::trans("payment-service.callback-charge-success.paid-failed");
                    if ($orderExists->pay_state === self::PAY_STATE_PAID) {
                        $payStatus = Helper::trans("payment-service.callback-charge-success.paid-success");
                    }
                    throw new ExistPaidException($chargeOrderId . $payStatus . Helper::trans("payment-service.callback-charge-success.duplicate-callback"));
                }
                throw new \Exception(Helper::trans("payment-service.callback-charge-success.unpaid-not-exist"));
            }

            $orderCharge->pay_state = self::PAY_STATE_PAID;
            $orderCharge->paid_at = Carbon::now();
            $orderCharge->payment_id = $paymentId;
            $orderCharge->meta = $meta;
            $orderCharge->service_fee_rate = $orderCharge->getServiceFeeRate();//服务费费率
            $orderCharge->service_fee_amount = $orderCharge->getServiceFeeAmount($orderCharge->amount, $orderCharge->service_fee_rate);//服务费金额
            $orderCharge->actual_deposit_amount = $orderCharge->getActualDepositAmount($orderCharge->amount, $orderCharge->service_fee_rate);//实际入账金额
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
            $orderCharge = ChargeOrder::query()
                ->where('charge_order_id', $chargeOrderId)
                ->where('pay_state', self::PAY_STATE_UNPAID)
                ->lockForUpdate()
                ->first();
            if (!$orderCharge) {
                //判断是否已存在已完成的订单，包括已支付成功和已失败
                $orderExists = ChargeOrder::query()
                    ->where('charge_order_id', $chargeOrderId)
                    ->whereIn('pay_state', [self::PAY_STATE_PAID, self::PAY_STATE_PAID_FAILED])->first();
                if ($orderExists) {
                    $payStatus = "已支付失败";
                    if ($orderExists->pay_state === self::PAY_STATE_PAID) {
                        $payStatus = "已支付成功";
                    }
                    throw new ExistPaidException($chargeOrderId . $payStatus . "，重复回调或调用");
                }
                throw new \Exception("未支付状态的充值记录不存在");
            }

            $orderCharge->pay_state = self::PAY_STATE_PAID_FAILED;
            if (!empty($paymentId)) {
                $orderCharge->payment_id = $paymentId;
            }
            $orderCharge->meta = $meta;
            $orderCharge->save();
        });
    }

    /**
     * 设置发起支付时间，格式 Y-m-d H:i:s
     * @param $dataTime
     * @return void
     */
    public function setChargeAtTime($dataTime): void
    {
        $this->chargeAt = $dataTime;
    }

    /**
     * 设置发给支付平台的金额
     * @param $amount
     * @return void
     */
    public function setReqPaymentAmount($amount): void
    {
        $this->reqPaymentAmount = $amount;
    }

    /**
     * 设置汇率和币种
     * @param float $currentExchangeRate 入账金额到支付金额转换汇率
     * @param string|null $paymentAmountCurrency 充值支付金额提交给支付平台对应币种（汇聚为人民币）
     * @return void
     */
    public function setExchangeRateAndPaymentAmountCurrency(float $currentExchangeRate, ?string $paymentAmountCurrency): void
    {
        $this->currentExchangeRate = $currentExchangeRate;
        $this->paymentAmountCurrency = $paymentAmountCurrency;
    }

    /**
     * 从支付平台获取对应充值记录的信息数据，方便检查数据是否正常
     * @param ChargeOrder $accountChargeOrder
     * @param array $apiResponse API接口返回信息，方便单元测试
     * @return array
     */
    public function orderQueryStrategy(ChargeOrder $accountChargeOrder, array $apiResponse = []): array
    {
        $return = [
            'state' => false,
            'code' => 500,
            'data' => [],
            'msg' => '',
        ];
        $resData = [
            'amount_exist' => false,            //返回是否存在金额字段
            'amount' => 0,                      //支付金额
            'my_order_no' => '',                //我们的支付订单号
            'payment_order_no' => '',           //支付平台唯一性ID
            'success_order_status' => false,            //支付成功失败的状态
            'pay_state' => PaymentService::PAY_STATE_UNPAID,  //支付对应状态，未支付、已支付、支付失败
            'payment_order_status' => '',       //支付平台完整的支付状态
            'pay_time' => '',                   //支付时间
            'payment_data' => [],               //支付平台返回完整数据
        ];
        try {
            //汇聚支付
            if ($this->payment == PaymentService::JOINPAY_NAME) {
                switch ($this->subPaymentName) {
                    case PaymentService::JOINPAY_SUB_PAYMENT_BANK:
                        $res = $apiResponse;
                        if (empty($apiResponse)) {
                            $res = JoinPayBankQueryService::queryOrderRequest($accountChargeOrder->charge_order_id, $accountChargeOrder->charge_at);
                        }
                        if (!$res['state']) {
                            //请求失败
                            $return = [
                                'state' => false,
                                'code' => 501,
                                'data' => $res['data'],
                                'msg' => $res['msg']
                            ];
                        } else {
                            if (!in_array($res['data']['body']['biz_code'], ['JS000000', 'JS100000', 'JS300000'])) {
                                $return = [
                                    'state' => false,
                                    'code' => 502,
                                    'data' => $res['data']['body'],
                                    'msg' => $res['data']['body']['biz_msg'],
                                ];
                            } else {
                                $bodyData = $res['data']['data'];
                                $resData['amount_exist'] = true;
                                $resData['amount'] = $bodyData['order_amount'];
                                $resData['my_order_no'] = $bodyData['mch_order_no'];
                                $resData['payment_order_no'] = $bodyData['jp_order_no'];
                                //P1000=交易成功 交易失败=P2000 交易处理中=P3000 订单已取消=P4000 风控阻断=P5000  订单已关闭=P6000
                                $resData['payment_order_status'] = $bodyData['order_status'];
                                if ($bodyData['order_status'] == 'P1000') {
                                    $resData['order_status'] = true;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_PAID;
                                } elseif ($bodyData['order_status'] == 'P3000') {
                                    //交易处理中=P3000
                                    $resData['order_status'] = false;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_UNPAID;
                                } else {
                                    //其它全部当做失败
                                    $resData['order_status'] = false;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_PAID_FAILED;
                                }
                                $resData['pay_time'] = $bodyData['pay_success_time'] ?? ""; //订单支付成功时间非必返回
                                $resData['payment_data'] = $bodyData;
                                $return = [
                                    'state' => true,
                                    'code' => 200,
                                    'data' => $resData,
                                ];
                            }
                        }
                        break;
                    case PaymentService::JOINPAY_SUB_PAYMENT_ALIPAY:
                    case PaymentService::JOINPAY_SUB_PAYMENT_WECHAT:
                        $res = $apiResponse;
                        if (empty($apiResponse)) {
                            $res = JoinPayUniQueryService::queryOrderRequest($accountChargeOrder->charge_order_id);
                        }
                        if (!$res['state']) {
                            //请求失败
                            $return = [
                                'state' => false,
                                'code' => 501,
                                'data' => $res['data'],
                                'msg' => $res['msg']
                            ];
                        } else {
                            $bodyData = $res['data']['body'];
                            if (!in_array($bodyData['rb_Code'], ['100', '101', '102'])) {
                                $return = [
                                    'state' => false,
                                    'code' => 502,
                                    'data' => $bodyData,
                                    'msg' => $bodyData['rc_CodeMsg']
                                ];
                            } else {
                                //100=成功  101=失败  102=订单处理中，表示平台方已创建订单但未支付成功
                                $resData['amount_exist'] = true;
                                $resData['amount'] = $bodyData['r3_Amount'];
                                $resData['my_order_no'] = $bodyData['r2_OrderNo'];
                                $resData['payment_order_no'] = $bodyData['r5_TrxNo'];
                                //100:成功，101:失败，102:已创建
                                $resData['payment_order_status'] = $bodyData['ra_Status'];
                                if ($bodyData['ra_Status'] == '100') {
                                    //100:成功
                                    $resData['order_status'] = true;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_PAID;
                                } elseif ($bodyData['ra_Status'] == '101') {
                                    //101:失败
                                    $resData['order_status'] = false;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_PAID_FAILED;
                                } else {
                                    //102:已创建 或其它全部为支付中
                                    $resData['order_status'] = false;
                                    $resData['pay_state'] = PaymentService::PAY_STATE_UNPAID;
                                }
                                $resData['pay_time'] = $bodyData['rf_PayTime'];
                                $resData['payment_data'] = $bodyData;
                                $return = [
                                    'state' => true,
                                    'code' => 200,
                                    'data' => $resData,
                                ];
                            }
                        }
                        break;
                }
            }
        } catch (\Throwable $e) {
            $return = [
                'state' => false,
                'code' => 550,
                'data' => ['trace' => $e->getTraceAsString(), 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()],
                'msg' => Helper::trans("payment-service.order-query-strategy.exception") . $e->getMessage()
            ];
        }
        return $return;
    }
}
