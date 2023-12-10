<?php

namespace App\Services\Payment;

use App\Helper;
use App\Services\ExchangeRate;
use App\Warehouse;
use Exception;

class JoinPayUniService
{
    public const ENDPOINT = 'https://www.joinpay.com/trade/uniPayApi.action';

    public const FRP_CODE_WEIXIN = 'WEIXIN_NATIVE';

    public static function params($amount, $userId, $currency = Warehouse::CURRENCY_USD)
    {
        $originAmount = $amount;
        $paymentService = self::paymentServiceClass();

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
            $amount = 0.10;
        }
        # amount 必须有两位小数
        $amount = number_format($amount, 2, '.', '');

        $params = [
            'p0_Version' => '2.1',
            'p1_MerchantNo' => config('payments.joinpay.MERCHANT_NO'),
            'p2_OrderNo' => $paymentService->getChargeOrderId($userId),
            'p3_Amount' => $amount,
            'p4_Cur' => '1',
            'p5_ProductName' => 'Zipto （' . $userId . '）, ' . $exchangeRate,
            'p6_ProductDesc' => '',
            'p7_Mp' => $originAmount . '|' . $userId . '|' . $currency,
            'p9_NotifyUrl' => route('home.online-charge.joinpay-callback'),
            'q1_FrpCode' => self::FRP_CODE_WEIXIN,
            'q2_MerchantBankCode' => '',
            'q3_SubMerchantNo' => '',
            'q4_IsShowPic' => '1',
            'q5_OpenId' => '',
            'q6_AuthCode' => '',
            'q7_AppId' => '',
            'q8_TerminalNo' => '',
            'q9_TransactionModel' => '',
            'qa_TradeMerchantNo' => config('payments.joinpay.TRADER_MERCHANT_NO'),
            'qb_buyerId' => '',
            'qj_DJPlan' => '',
        ];

        return [$paymentService, $params];
    }

    public static function sign($params)
    {
        ksort($params);
        $items = array_values($params);
        array_push($items, config('payments.joinpay.MERCHANT_KEY'));
        return md5(join('', $items));
    }

    /**
     * 整理微信支付参数
     * @param float $amount 支付金额
     * @param int $userId 用户id
     * @param string $currency 币种类型
     * @return array
     * @throws Exception
     */
    public static function paramsWithSign($amount, $userId, $currency = Warehouse::CURRENCY_USD)
    {
        list($paymentService, $params) = JoinPayUniService::params($amount, $userId, $currency);
        $sign = JoinPayUniService::sign($params);
        $params['hmac'] = $sign;
        return [$paymentService, $params];
    }

    private static function paymentServiceClass()
    {
        return new PaymentService(PaymentService::JOINPAY_NAME);
    }
}
