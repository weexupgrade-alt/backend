<?php

namespace App\Services\Payment;

use App\Helper;
use App\Incrementer;
use App\Services\ExchangeRate;
use Exception;
use Illuminate\Support\Facades\Http;

class JoinPayBankService
{
    const ENDPOINT = 'https://api.joinpay.com/netpay';

    const TRADER_MERCHANT_NO = '777106500239472';
//    const MERCHANT_NO = '888106900005727';
    const MERCHANT_NO = '888100000002340';

//    const MERCHANT_KEY = '3f5e41e478f648f1a3bc5333080f3d3a';
    const MERCHANT_KEY = 'f3561f668ee612c325981af1c5696c10';

    public static function params($amount, $userId)
    {
//        $originAmount = $amount;
//        $today = date('ymd');
//        $namespace = 'joinpay' . $userId . $today;
//
//        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);
//
//        $exchangeRate = ExchangeRate::getRate();
//
//        if (!$exchangeRate) {
//            throw new Exception("Cant get current rate.");
//        }
//
//        $amount = Helper::roundUp($amount * $exchangeRate, 2);

        // 开发环境
//        if (env('PAYPAL_MODE', 'sandbox') != 'live') {
//            $amount = 0.10;
//        }

        $params = [
            'method' => 'netPay.prePay',
            'version' => '1.0',
            'data' => json_encode([
//                商户订单号 ,自定义
                'mch_order_no' => str_random(32),
//                交易请求时间，格式为 yyyy-MM-dd HH:mm:ss
                "mch_req_time" => date('Y-m-d H:i:s'),
                "order_amount" => 0.01,
                "callback_url" => route('home.online-charge.joinpay-callback'),
                "pay_way_code" => "ICBC_NET_B2C",
                "order_desc" => "测试订单",
                "page_url" => "http://www.baidu.com",
            ]),
            'rand_str' => str_random(32),
            'sign_type' => '2',
            'mch_no' => self::MERCHANT_NO,
            'sign' => '', //todo: 签名
            'sec_key' => self::MERCHANT_KEY,
        ];
        return $params;
    }

    public static function sign($params)
    {
        $items = array_values($params);
        array_push($items, self::MERCHANT_KEY);
        // todo : need rsa
        return md5(join('', $items));
    }

    public static function redirectUrl($amount, $userId)
    {
        $params = JoinPayGatewayService::params($amount, $userId);
        $sign = JoinPayGatewayService::sign($params);
        $params['hmac'] = $sign;

        return self::ENDPOINT . '?' . http_build_query($params);
    }

    public static function paramsWithSign($amount, $userId)
    {
        $params = JoinPayGatewayService::params($amount, $userId);
        $sign = JoinPayGatewayService::sign($params);
        return $params;
    }

    public static function run(){
        $params = self::params(1, 1);
        $sign = self::sign($params);
        $params['sign'] = $sign;
        $url = self::ENDPOINT . '?' . http_build_query($params);
        var_dump($params);
        $response = Http::post($url, $params);
        dd($response->json());
    }
}
