<?php

namespace App\Services\Payment;

use App\Helper;
use App\Incrementer;
use App\Services\ExchangeRate;
use Exception;

class JoinPayGatewayService
{
    const ENDPOINT = 'https://www.joinpay.com/gateway/gateway_init.action';
    // const MERCHANT_NO = '888100000002365';
    // const MERCHANT_KEY = '8d61198f505a4e06865a4734a0403d29';

    const TRADER_MERCHANT_NO = '777106500239472';
    const MERCHANT_NO = '888106900005727';
    const MERCHANT_KEY = '3f5e41e478f648f1a3bc5333080f3d3a';

    public static function params($amount, $userId)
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
            'p1_MerchantNo' => self::MERCHANT_NO,
            'p2_OrderNo' => $today . $userId . $id,
            'p3_Amount' => $amount,
            'p4_Cur' => '1',
            'p5_ProductName' => 'Zipto （' . $userId . '）, ' . $exchangeRate,
            'p6_Mp' => $originAmount . '|' . $userId,
            'p7_ReturnUrl' => route('home.online-charge.joinpay-callback'),
            'p8_NotifyUrl' => route('home.online-charge.joinpay-callback'),
            'p9_FrpCode' => '',
            'pa_OrderPeriod' => '0',
        ];

        return $params;
    }

    public static function sign($params)
    {
        $items = array_values($params);
        array_push($items, self::MERCHANT_KEY);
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
        $params['hmac'] = $sign;

        return $params;
    }
}
