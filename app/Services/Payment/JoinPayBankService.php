<?php

namespace App\Services\Payment;

use App\AccountChargeOrder;
use App\Helper;
use App\Incrementer;
use App\Services\ExchangeRate;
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
        $originAmount = $amount;
        $today = date('ymd');
        $namespace = 'joinpay' . $userId . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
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
            'mch_order_no' => $today . $userId . $id,
            "mch_req_time" => now('Asia/Shanghai')->format("Y-m-d H:i:s"), # 时区一定要设置为北京时间
            "order_amount" => $amount,
            "callback_url" => route('home.online-charge.joinpay-callback-bank'),
            "page_url" => Helper::frontendUrl() . "/home/user-statements",
            "pay_way_code" => $bank,
            'callback_param' => json_encode([
                'user_id' => $userId,
                'amount' => $originAmount,
                'currency' => $currency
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
        return RequestUtil::doRequest(self::ENDPOINT, $request, $secretKey, true);
    }

    /**
     * 从 joinpay 获取回调
     */
    public static function joinpayCallback(\Illuminate\Http\Request $request)
    {
        $data = $request->all();

        $sortedString = SignUtil::getSortedStringByArr($data);

        $verify =  RSAUtil::verify($sortedString, $data['sign'], config('payments.joinpay.plat_public_key'));
        Helper::writeLog('payment', 'joinpay-callback-bank: 签名校验' .  ($verify ? '成功' : '失败'));

        if (!$verify) {
            NotifyServer::sendError('joinpay callback sign verify error' . json_encode($data));
            return 'error';
        }
        if (!is_array($data['data'])) {
            $data['data'] = json_decode($data['data'], true);
        }

        try {
            \DB::transaction(function () use ($data, $request) {
                $orderNumber = $data['data']['mch_order_no'];

                $order = AccountChargeOrder::query()
                    ->where('payment_id', $orderNumber)
                    ->lockForUpdate()
                    ->first();
                $callback_para = json_decode($data['data']['callback_param'], true);

                if (is_null($order)) {
                    $order = new AccountChargeOrder([
                        'amount' => $callback_para['amount'],
                        'currency' => $callback_para['currency'],
                        'payment' => 'joinpay',
                        'user_id' => $callback_para['user_id'],
                        'payment_id' => $orderNumber,
                        'meta' => $data
                    ]);

                    $bank_code = $data['data']['bank_code'] . '_' . $data['data']['product_type'];
                    $bank_name = self::getBankName($bank_code);

                    $order->save();
                    $order->pay("joinpay: 网银支付，银行：{$bank_name}，订单号：{$orderNumber}");
                }
            });
        } catch (Exception $e) {
            $message = $e->getMessage();
            \Log::error('joinpay exception: ' . json_encode($data) . ' message : ' . $message);
            NotifyServer::sendError('joinpay callback exception: ' . json_encode($data) . ' message : ' . $message);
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
}
