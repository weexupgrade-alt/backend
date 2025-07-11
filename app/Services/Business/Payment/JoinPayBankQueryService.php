<?php

namespace App\Services\Business\Payment;

use App\Helper;

class JoinPayBankQueryService extends JoinPayBankService
{
    public const URL_QUERY_ORDER_ENDPOINT = 'https://api.joinpay.com/query';

    /**
     * 调用订单查询API获取订单数据
     * @param $chargeOrderId
     * @param $chargeAt
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public static function queryOrderRequest($chargeOrderId, $chargeAt)
    {
        $params = [
            'mch_order_no' => $chargeOrderId,
            "org_mch_req_time" => $chargeAt
        ];
        Helper::writeLog('payment', 'joinpay-bank-query-order param: ' . json_encode($params));
        $res = self::request("netPay.query", self::URL_QUERY_ORDER_ENDPOINT, $params);
        Helper::writeLog('payment', 'joinpay-bank-query-order res:' . json_encode($res));
        return $res;
    }
}
