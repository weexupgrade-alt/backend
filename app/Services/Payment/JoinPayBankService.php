<?php

namespace App\Services\Payment;

use App\Helper;
use App\Incrementer;
use App\Services\ExchangeRate;
use App\Services\Payment\JoinPaySDK\entity\Request;
use App\Services\Payment\JoinPaySDK\entity\SecretKey;
use App\Services\Payment\JoinPaySDK\utils\RandomUtil;
use App\Services\Payment\JoinPaySDK\utils\RequestUtil;
use Exception;
use Illuminate\Support\Facades\Http;

class JoinPayBankService
{
    const ENDPOINT = 'https://api.joinpay.com/netpay';

    const TRADER_MERCHANT_NO = '777106500239472';
    const MERCHANT_NO = '888106900005727';

    const MERCHANT_KEY = '3f5e41e478f648f1a3bc5333080f3d3a';

    public static function params($amount, $userId,$bank)
    {
        $originAmount = $amount;
        $today = date('ymd');
        $namespace = 'joinpay' . $userId . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
        $exchangeRate = ExchangeRate::getRate();
        if (!$exchangeRate) {
            throw new Exception("Cant get current rate.");
        }
        $amount = Helper::roundUp($amount * $exchangeRate, 2);

        // 开发环境
        if (env('PAYPAL_MODE', 'sandbox') != 'live') {
            $amount = 0.10;
        }

        $params = [
            'method' => 'netPay.prePay',
            'version' => '1.0',
            'data' => json_encode([
//                商户订单号 ,自定义
                'mch_order_no' => $today . $userId . $id,
//                交易请求时间，格式为 yyyy-MM-dd HH:mm:ss
                "mch_req_time" => date('Y-m-d H:i:s'),
                "order_amount" => $amount,
                "callback_url" => route('home.online-charge.joinpay-callback'),
                "pay_way_code" => $bank,
                "order_desc" => 'Zipto （' . $userId . '）, ' . $exchangeRate,
                "page_url" => "http://www.baidu.com",
            ]),
            'rand_str' => str_random(32),
            'sign_type' => '2',
            'mch_no' => self::MERCHANT_NO,
            'sec_key' => self::MERCHANT_KEY,
        ];
        return $params;
    }


    public static function redirectUrl($amount, $userId)
    {
        $params = JoinPayGatewayService::params($amount, $userId);
        $sign = JoinPayGatewayService::sign($params);
        $params['hmac'] = $sign;

        return self::ENDPOINT . '?' . http_build_query($params);
    }

    public static function paramsWithSign($amount, $userId,$bank)
    {
        $params = self::params($amount, $userId, $bank);
        $sign = self::sign($params);
        $params['sign'] = $sign;
        return $params;
    }

    /**
     * 向 joinpay 发起请求
     */
    public static function requestJoinPay($amount, $userId,$bank){
        $originAmount = $amount;
        $today = date('ymd');
        $namespace = 'joinpay' . $userId . $today;
        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
        $exchangeRate = ExchangeRate::getRate();
        if (!$exchangeRate) {
            throw new Exception("Cant get current rate.");
        }
        $amount = Helper::roundUp($amount * $exchangeRate, 2);

        // 开发环境
        if (env('PAYPAL_MODE', 'sandbox') != 'live') {
            $amount = 0.10;
        }
        # amount 必须有两位小数
        $amount = number_format($amount, 2, '.', '');

        # 时区一定要设置为北京时间
        ini_set('date.timezone','Asia/Shanghai');
        $data["mch_req_time"] = date('Y-m-d H:i:s');
        $data = [
            'mch_order_no' => $today . $userId . $id,
            "mch_req_time" => date('Y-m-d H:i:s'),
            "order_amount" => $amount,
            // todo: 需要改回来
            "callback_url" => "http://www.baidu.com",
            "page_url" => "http://www.baidu.com",
            "pay_way_code" => $bank,
            "order_desc" => 'Zipto （' . $userId . '）, ' . $exchangeRate,
        ];

//        var_dump($data);exit;





        $request = new Request();
        $request->setMethod("netPay.prePay");
        $request->setVersion("1.0");
        $request->setMchNo("888106900005727");
        $request->setSignType("2");
        $request->setRandStr(RandomUtil::randomStr(32));
        $request->setData($data);
        $request->setSecKey("");//rsa有效

        $secretKey = new SecretKey();
        $mchPrivateKey = config('payments.joinpay.mac_private_key');
        $platPublicKey = config('payments.joinpay.plat_public_key');

        $secretKey->setReqSignKey($mchPrivateKey);//签名：使用商户私钥
        $secretKey->setRespVerifyKey($platPublicKey);//验签：使用平台公钥
        $secretKey->setSecKeyEncryptKey($platPublicKey);//sec_key加密：使用平台公钥
        $secretKey->setSecKeyDecryptKey($mchPrivateKey);//sec_key解密：使用商户私钥
        $url = self::ENDPOINT;
        $html = RequestUtil::doRequest($url, $request, $secretKey,true);
        return $html;
    }

    public static function run(){

//        $data["mch_order_no"] = "202209098100010";
//        $data["order_amount"] = "0.01";

//        date_default_timezone_set('America/New_York');
//        ini_set('date.timezone','Asia/Shanghai');
//        $data["mch_req_time"] = date('Y-m-d H:i:s');
        // 设置时区为 纽约时间

//        var_dump($data['mch_req_time']);

//        $data["order_desc"] = "测试sdk-php7";
//        $data["callback_url"] = "http://www.baidu.com";
        $data["page_url"] = "http://www.baidu.com";
        $data["pay_way_code"] = "CCB_NET_B2C";

        $request = new Request();
        $request->setMethod("netPay.prePay");
        $request->setVersion("1.0");
        $request->setMchNo("888106900005727");
        $request->setSignType("2");
        $request->setRandStr(RandomUtil::randomStr(32));
        $request->setData($data);
        $request->setSecKey("");//rsa有效

        $secretKey = new SecretKey();
        $mchPrivateKey = config('payments.joinpay.mac_private_key');
        $platPublicKey = config('payments.joinpay.plat_public_key');

        $secretKey->setReqSignKey($mchPrivateKey);//签名：使用商户私钥
        $secretKey->setRespVerifyKey($platPublicKey);//验签：使用平台公钥
        $secretKey->setSecKeyEncryptKey($platPublicKey);//sec_key加密：使用平台公钥
        $secretKey->setSecKeyDecryptKey($mchPrivateKey);//sec_key解密：使用商户私钥

        $url = "https://api.joinpay.com/netpay";
        try {
            $response = RequestUtil::doRequest($url, $request, $secretKey);
            if ($response->isSuccess()) {//受理成功
                $dataArr = json_decode($response->getData(), true);
                if($dataArr["order_status"] == "P1000"){//订单交易成功
                    echo "SUCCESS, Response = ";
                    print_r($response);
                }else{
                    echo "FAIL OR PROCESSING OR UNKNOWN, Response = ";
                    print_r($dataArr);
                }
            }else{
                echo "受理失败, Response = ";
                print_r($response);
            }
        } catch (Exception $e) {
            print_r($e);
        }

    }
}
