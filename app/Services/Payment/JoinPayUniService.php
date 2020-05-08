<?php

namespace App\Services\Payment;

use App\Helper;
use App\Incrementer;
use App\Services\ExchangeRate;
use Exception;

class JoinPayUniService
{
    const ENDPOINT = 'https://www.joinpay.com/trade/uniPayApi.action';

    const TRADER_MERCHANT_NO = '777106500239472';
    const MERCHANT_NO = '888106900005727';
    const MERCHANT_KEY = '3f5e41e478f648f1a3bc5333080f3d3a';

    const FRP_CODE_WEIXIN = 'WEIXIN_NATIVE';
    const FRP_CODE_UNION = 'UNIONPAY_NATIVE';

    public static function params($amount, $userId, $frpCode)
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
            'p0_Version' => '1.0',
            'p1_MerchantNo' => self::MERCHANT_NO,
            'p2_OrderNo' => $today . $userId . $id,
            'p3_Amount' => $amount,
            'p4_Cur' => '1',
            'p5_ProductName' => 'Zipto （' . $userId . '）, ' . $exchangeRate,
            'p6_ProductDesc' => '',
            'p7_Mp' => $originAmount . '|' . $userId,
            'p8_ReturnUrl' => route('home.online-charge.joinpay-callback'),
            'p9_NotifyUrl' => route('home.online-charge.joinpay-callback'),
            'q1_FrpCode' => $frpCode,
            'q2_MerchantBankCode' => '',
            'q3_SubMerchantNo' => '',
            'q4_IsShowPic' => '1',
            'q5_OpenId' => '',
            'q6_AuthCode' => '',
            'q7_AppId' => '',
            'q8_TerminalNo' => '',
            'q9_TransactionModel' => '',
            'qa_TradeMerchantNo' => self::TRADER_MERCHANT_NO,
            'qb_buyerId' => '',
        ];

        return $params;
    }

    public static function sign($params, $withKey = true)
    {
        ksort($params);
        $items = array_values($params);
        if ($withKey) {
            array_push($items, self::MERCHANT_KEY);
        }
        \Log::info(join('', $items));
        return md5(join('', $items));
    }

    public static function redirectUrl($amount, $userId, $frpCode)
    {
        $params = JoinPayUniService::params($amount, $userId, $frpCode);
        $sign = JoinPayUniService::sign($params);
        $params['hmac'] = $sign;

        return self::ENDPOINT . '?' . http_build_query($params);
    }

    public static function paramsWithSign($amount, $userId, $frpCode)
    {
        $params = JoinPayUniService::params($amount, $userId, $frpCode);
        $sign = JoinPayUniService::sign($params);
        $params['hmac'] = $sign;

        return $params;
    }
}
