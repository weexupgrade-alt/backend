<?php

namespace App\Services\Business\Payment;

use App\Helper;
use App\Services\Business\Notify\NotifyServer;
use App\Services\External\ExchangeRate;
use App\Services\External\Payment\JoinPaySDK\entity\Request;
use App\Services\External\Payment\JoinPaySDK\entity\SecretKey;
use App\Services\External\Payment\JoinPaySDK\exceptions\ExistPaidException;
use App\Services\External\Payment\JoinPaySDK\utils\RequestUtil;
use App\Services\External\Payment\JoinPaySDK\utils\RSAUtil;
use App\Services\External\Payment\JoinPaySDK\utils\SignUtil;
use App\Services\Internal\Notify\Feishu;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class JoinPayBankService
{
    public const URL_PAY_ENDPOINT = 'https://api.joinpay.com/netpay';

    /**
     * 向 joinpay 发起请求
     */
    public static function requestJoinPay($amount, $userId, $bank, $currency)
    {
        $paymentService = self::paymentServiceClass();
        $originAmount = $amount;
        # 获取汇率
        $rateTimeBefore = microtime(true);
        $exchangeRate = ExchangeRate::getRate($currency);
        $rateTimeAfter = microtime(true);
        // @codingStandardsIgnoreLine
        Helper::writeLog('payment', '获取汇率耗时：' . ($rateTimeAfter - $rateTimeBefore) . '秒');

        if (!$exchangeRate) {
            throw new Exception("Cant get current rate.");
        }
        $amount = Helper::roundUp($amount * $exchangeRate, 2);

        // 开发环境
        if (env('PAYPAL_MODE', 'sandbox') != 'live') {
            $amount = 0.01;
        }
        # amount 必须有两位小数
        $amount = number_format($amount, 2, '.', '');

        $data = [
            'mch_order_no' => $paymentService->getChargeOrderId($userId),
            "mch_req_time" => now('Asia/Shanghai')->format("Y-m-d H:i:s"), # 时区一定要设置为北京时间
            "order_amount" => $amount,
            "callback_url" => route('home.online-charge.joinpay-callback-bank'),
            "page_url" => Helper::frontendUrl() . "/home/user-statements",
            "pay_way_code" => $bank,
            //callback_param字段是备注的String（50），callback_param过长就会提示：报文参数错误[callback_param过长]错误
            'callback_param' => $userId . '|' . $originAmount . '|' . $currency,
            "order_desc" => 'Zipto （' . $userId . '）, ' . $exchangeRate,
        ];
        $paymentService->setChargeAtTime($data['mch_req_time']);//设置支付时间
        $paymentService->setReqPaymentAmount($amount);//设置支付提交金额
        $paymentService->setExchangeRateAndPaymentAmountCurrency(floatval($exchangeRate), 'CNY');//设置汇率和币种

        Helper::writeLog('payment', 'joinpay-request-bank-params: ' . json_encode($data));

        $request = new Request();
        $request->setMethod("netPay.prePay");
        $request->setVersion("1.0");
        $request->setMchNo(config('payments.joinpay.MERCHANT_NO'));
        $request->setSignType("2");
        $request->setRandStr(Str::random(32)); # 32位随机字符串
        $request->setData($data);
        $request->setSecKey("");//rsa有效

        $secretKey = new SecretKey();
        $mchPrivateKey = config('payments.joinpay.mac_private_key');
        $platPublicKey = config('payments.joinpay.plat_public_key');

        $secretKey->setReqSignKey($mchPrivateKey);//签名：使用商户私钥
        $secretKey->setRespVerifyKey($platPublicKey);//验签：使用平台公钥
        $secretKey->setSecKeyEncryptKey($platPublicKey);//sec_key加密：使用平台公钥
        $secretKey->setSecKeyDecryptKey($mchPrivateKey);//sec_key解密：使用商户私钥
        return [$paymentService, RequestUtil::doRequest(self::URL_PAY_ENDPOINT, $request, $secretKey, true)];
    }

    /**
     * 请求封装
     * @param string $method 方法名
     * @param string $url 地址
     * @param array $params 参数
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public static function request(string $method, string $url, array $params): array
    {
        //统一返回数组
        $return = [
            'state' => false,
            'code' => 500,
            'data' => [],
            'msg' => '',
        ];

        $request = new Request();
        $request->setMethod($method);
        $request->setVersion("1.1");
        $request->setMchNo(config('payments.joinpay.MERCHANT_NO'));
        $request->setSignType("2");
        $request->setRandStr(Str::random(32)); # 32位随机字符串
        $request->setData($params);
        $request->setSecKey("");//rsa有效

        $secretKey = new SecretKey();
        $mchPrivateKey = config('payments.joinpay.mac_private_key');
        $platPublicKey = config('payments.joinpay.plat_public_key');

        $secretKey->setReqSignKey($mchPrivateKey);//签名：使用商户私钥
        $secretKey->setRespVerifyKey($platPublicKey);//验签：使用平台公钥
        $secretKey->setSecKeyEncryptKey($platPublicKey);//sec_key加密：使用平台公钥
        $secretKey->setSecKeyDecryptKey($mchPrivateKey);//sec_key解密：使用商户私钥

        try {
            $res = RequestUtil::doRequest($url, $request, $secretKey, true);
            /** @psalm-suppress InvalidScalarArgument */
            $dataBody = json_decode($res, true);
            //"resp_code" => "SUCCESS"
            if (!isset($dataBody['resp_code']) || (isset($dataBody['resp_code']) && $dataBody['resp_code'] != 'SUCCESS')) {
                $return['msg'] = Helper::trans('join-pay-bank.request.fail');
                $return['code'] = 501;
                $return['data'] = ['body' => $dataBody];
                return $return;
            }
            $return['state'] = true;
                $return['msg'] = Helper::trans('join-pay-bank.request.success');
            $return['code'] = 200;
            $return['data'] = ['data' => json_decode($dataBody['data'], true), 'body' => $dataBody];
            return $return;
        } catch (\Throwable $e) {
            $return['msg'] = Helper::trans('join-pay-bank.request.exception', ['message' => $e->getMessage()]);
            $return['code'] = 550;
            $return['data'] = ['url' => $url, 'params' => $params, 'trace' => $e->getTraceAsString(), 'message' => $e->getMessage()];
            return $return;
        }
    }

    /**
     * 从 joinpay 获取回调
     */
    public static function joinpayCallback(\Illuminate\Http\Request $request)
    {
        $data = $request->all();

        $sortedString = SignUtil::getSortedStringByArr($data);

        $verify = RSAUtil::verify($sortedString, $data['sign'], config('payments.joinpay.plat_public_key'));
        // @codingStandardsIgnoreLine
        Helper::writeLog('payment', 'joinpay-callback-bank: 签名校验' . ($verify ? '成功' : '失败'));

        if (!$verify) {
            NotifyServer::sendError('joinpay callback sign verify error' . json_encode($data), [
                Feishu::TAG_RECHARGE
            ], Feishu::LEVEL_CRITICAL);
            return 'error';
        }
        if (!is_array($data['data'])) {
            $data['data'] = json_decode($data['data'], true);
        }

        //没有order_status返回error，不返回success 汇聚会持续回调
        if (!isset($data['data']['order_status'])) {
            Helper::writeLog('payment', 'joinpay-callback-bank-no-data.order_status : ' . json_encode($data));
            return 'error';
        }

        //官方文档 https://www.joinpay.com/open-platform/pages/document.html?apiName=%E7%BD%91%E9%93%B6%E6%94%AF%E4%BB%98&id=5
        //订单状态（order_status）说明文档 https://www.joinpay.com/open-platform/pages/document.html?apiName=%E7%BD%91%E9%93%B6%E6%94%AF%E4%BB%98&id=5
        if ($data['data']['order_status'] == 'P1000') {
            //order_status=P1000才为支付成功
            try {
                $orderNumber = $data['data']['mch_order_no'];
                $bank_code = $data['data']['bank_code'] . '_' . $data['data']['product_type'];
                $bankName = self::getBankName($bank_code);
                $remark = Helper::trans('join-pay-bank.joinpay-callback.remark', ['bank_name' => $bankName, 'order_number' => $orderNumber]);
                $paymentService = new PaymentService(PaymentService::JOINPAY_NAME);
                $paymentService->callbackChargeSuccess($orderNumber, $orderNumber, $data, $remark);
            } catch (Exception $e) {
                $message = $e->getMessage();
                $level = Feishu::LEVEL_CRITICAL;
                //如果重复回调的 如果是有记录 但是已经支付成功或已支付失败的就推info
                if ($e instanceof ExistPaidException) {
                    $level = Feishu::LEVEL_INFO;
                }
                Log::error('joinpay exception: ' . json_encode($data) . ' message : ' . $message);
                Helper::writeLog('payment', 'joinpay-callback-bank-error: ' . json_encode($data) . ' message : ' . $message);
                NotifyServer::sendError('joinpay callback exception: ' . json_encode($data) . ' message : ' . $message, [
                    Feishu::TAG_RECHARGE,
                ], $level);
                return 'error';
            }
        } else {
            //非P1000状态直接标识充值记录状态为失败
            Helper::writeLog('payment', 'joinpay-callback-bank-no-data.order_status : ' . json_encode($data) . ',data.order_status!=P1000');
            try {
                $orderNumber = $data['data']['mch_order_no'];
                $paymentService = new PaymentService(PaymentService::JOINPAY_NAME);
                $paymentService->callbackChargeFailed($orderNumber, $orderNumber, $data);
            } catch (Exception $e) {
                $message = $e->getMessage();
                $level = Feishu::LEVEL_CRITICAL;
                //如果重复回调的 如果是有记录 但是已经支付成功或已支付失败的就推info
                if ($e instanceof ExistPaidException) {
                    $level = Feishu::LEVEL_INFO;
                }
                Log::error('joinpay exception: ' . json_encode($data) . ' message : ' . $message);
                Helper::writeLog('payment', 'joinpay-callback-bank-error: ' . json_encode($data) . ' message : ' . $message);
                NotifyServer::sendError('joinpay callback exception: ' . json_encode($data) . ' message : ' . $message, [
                    Feishu::TAG_RECHARGE,
                ], $level);
                return 'error';
            }
        }
        return 'success';
    }

    private static function getBankName($bank_code)
    {
        $name = Helper::trans('join-pay-bank.get-bank-name.unknown-bank');
        // 去配置文件中找对应的银行名称
        $bank_list = config('payments.joinpay.bank_list');
        foreach ($bank_list as $bank) {
            if ($bank[0] == $bank_code) {
                return $bank[1];
            }
        }
        return $name;
    }

    private static function paymentServiceClass()
    {
        return new PaymentService(PaymentService::JOINPAY_NAME, PaymentService::JOINPAY_SUB_PAYMENT_BANK);
    }
}
