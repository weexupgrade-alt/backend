<?php

namespace App\Services\Payment;

use App\AccountChargeOrder;
use App\Helper;
use App\Services\ExchangeRate;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\Services\Payment\JoinPaySDK\entity\Request;
use App\Services\Payment\JoinPaySDK\entity\SecretKey;
use App\Services\Payment\JoinPaySDK\utils\RequestUtil;
use App\Services\Payment\JoinPaySDK\utils\RSAUtil;
use App\Services\Payment\JoinPaySDK\utils\SignUtil;
use Exception;
use Illuminate\Support\Str;

class JoinPayBankService
{
    public const ENDPOINT = 'https://api.joinpay.com/netpay';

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
            'callback_param' => json_encode([
                'user_id' => $userId,
                'amount' => $originAmount,
                'currency' => $currency,
            ]),
            "order_desc" => 'Zipto （' . $userId . '）, ' . $exchangeRate,
        ];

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
        return [$paymentService, RequestUtil::doRequest(self::ENDPOINT, $request, $secretKey, true)];
    }

    /**
     * 从 joinpay 获取回调
     */
    public static function joinpayCallback(\Illuminate\Http\Request $request)
    {
        $data = $request->all();

        $sortedString = SignUtil::getSortedStringByArr($data);

        $verify = RSAUtil::verify($sortedString, $data['sign'], config('payments.joinpay.plat_public_key'));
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

        try {
            $orderNumber = $data['data']['mch_order_no'];
            $bank_code = $data['data']['bank_code'] . '_' . $data['data']['product_type'];
            $bankName = self::getBankName($bank_code);
            $remark = "joinpay: 网银支付，银行：{$bankName}，订单号：{$orderNumber}";
            $paymentService = new PaymentService(PaymentService::JOINPAY_NAME);
            $paymentService->callbackChargeSuccess($orderNumber, $orderNumber, $data, $remark);
        } catch (Exception $e) {
            $message = $e->getMessage();
            \Log::error('joinpay exception: ' . json_encode($data) . ' message : ' . $message);
            Helper::writeLog('payment', 'joinpay-callback-bank-error: ' . json_encode($data) . ' message : ' . $message);
            NotifyServer::sendError('joinpay callback exception: ' . json_encode($data) . ' message : ' . $message, [
                Feishu::TAG_RECHARGE,
            ], Feishu::LEVEL_CRITICAL);
            return 'error';
        }
        return 'success';
    }

    private static function getBankName($bank_code)
    {
        $name = "未知银行";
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
        return new PaymentService(PaymentService::JOINPAY_NAME);
    }
}
