<?php

namespace App\Services\Business\Payment;

use App\Helper;

class JoinPayUniQueryService extends JoinPayUniService
{
    protected static string $apiVersion = '2.5';

    public const URL_QUERY_ORDER_ENDPOINT = 'https://www.joinpay.com/trade/queryOrder.action';

    private static function queryOrderParams($chargeOrderId): array
    {
        $params = [
            'p0_Version' => self::$apiVersion,
            'p1_MerchantNo' => config('payments.joinpay.MERCHANT_NO'),
            'p2_OrderNo' => $chargeOrderId,
        ];
        $sign = self::sign($params);
        $params['hmac'] = $sign;
        return $params;
    }

    /**
     * 调用订单查询API获取订单数据
     * @param $chargeOrderId
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public static function queryOrderRequest($chargeOrderId): array
    {
        $params = self::queryOrderParams($chargeOrderId);
        Helper::writeLog('payment', 'joinpay-uni-query-order param: ' . json_encode($params));
        $res = self::request(self::URL_QUERY_ORDER_ENDPOINT, $params);
        Helper::writeLog('payment', 'joinpay-uni-query-order res:' . json_encode($res));
        return $res;
    }
}
