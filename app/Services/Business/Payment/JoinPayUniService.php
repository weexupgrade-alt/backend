<?php

namespace App\Services\Business\Payment;

use App\Helper;
use App\Http\Controllers\Home\OnlineChargeController;
use App\Services\External\ExchangeRate;
use App\Warehouse;
use Exception;
use GuzzleHttp\Client;

class JoinPayUniService
{
    //版本号
    protected static string $apiVersion = '2.1';

    public const URL_PAY_ENDPOINT = 'https://www.joinpay.com/trade/uniPayApi.action';

    public const FRP_CODE_WEIXIN = 'WEIXIN_NATIVE';
    public const FRP_CODE_ALIPAY = 'ALIPAY_NATIVE';

    /**
     * @throws Exception
     */
    public static function params($amount, $userId, $type, $currency = Warehouse::CURRENCY_USD)
    {
        $originAmount = $amount;
        # 支付类型
        $frpCode = match ($type) {
            OnlineChargeController::JOINPAY_WECHAT => self::FRP_CODE_WEIXIN,
            OnlineChargeController::JOINPAY_ALIPAY => self::FRP_CODE_ALIPAY,
            default => throw new Exception(Helper::trans('join-pay-uni-service.payment-service-class.payment-type-error')),
        };
        $paymentService = self::paymentServiceClass($frpCode);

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
            'p0_Version' => self::$apiVersion,
            'p1_MerchantNo' => config('payments.joinpay.MERCHANT_NO'),
            'p2_OrderNo' => $paymentService->getChargeOrderId($userId),
            'p3_Amount' => $amount,
            'p4_Cur' => '1',
            'p5_ProductName' => 'Zipto （' . $userId . '）, ' . $exchangeRate,
            'p6_ProductDesc' => '',
            'p7_Mp' => $originAmount . '|' . $userId . '|' . $currency,
            'p9_NotifyUrl' => route('home.online-charge.joinpay-callback'),
            'q1_FrpCode' => $frpCode,
            'q2_MerchantBankCode' => '',
            'q3_SubMerchantNo' => '',
            'q4_IsShowPic' => '1',
            'q5_OpenId' => '',
            'q6_AuthCode' => '',
            'q7_AppId' => '',
            'q8_TerminalNo' => '',
            'q9_TransactionModel' => '',//默认空有应答参数返回，rc_Result中返回html，需进行重定向跳转
            'qa_TradeMerchantNo' => config('payments.joinpay.TRADER_MERCHANT_NO'),
            'qb_buyerId' => '',
            'qj_DJPlan' => '',
        ];
        $paymentService->setReqPaymentAmount($amount);
        //设置汇率和币种
        $paymentService->setExchangeRateAndPaymentAmountCurrency(floatval($exchangeRate), 'CNY');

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
     * @param string $type 支付类型
     * @return array
     * @throws Exception
     */
    public static function paramsWithSign($amount, $userId, string $type, $currency = Warehouse::CURRENCY_USD)
    {
        list($paymentService, $params) = JoinPayUniService::params($amount, $userId, $type, $currency);
        $sign = JoinPayUniService::sign($params);
        $params['hmac'] = $sign;
        return [$paymentService, $params];
    }

    /**
     * @throws Exception
     */
    private static function paymentServiceClass($frpCode): PaymentService
    {
        switch ($frpCode) {
            case self::FRP_CODE_ALIPAY:
                return new PaymentService(PaymentService::JOINPAY_NAME, PaymentService::JOINPAY_SUB_PAYMENT_ALIPAY);
            case self::FRP_CODE_WEIXIN:
                return new PaymentService(PaymentService::JOINPAY_NAME, PaymentService::JOINPAY_SUB_PAYMENT_WECHAT);
            default:
                throw new Exception(Helper::trans('join-pay-uni-service.payment-service-class.payment-type-error'));
        }
    }

    /**
     * 请求封装
     * @param string $url 地址
     * @param array $params 参数
     * @return array
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public static function request(string $url, array $params): array
    {
        //统一返回数组
        $return = [
            'state' => false,
            'code' => 500,
            'data' => [],
            'msg' => '',
        ];
        try {
            $client = new Client();
            $response = $client->request('POST', $url, [
                'form_params' => $params
            ]);

            $body = json_decode((string)$response->getBody(), true);
            $resBody = $body;

            Helper::writeLog('payment', 'joinpay-uni-request url:' . $url . ',params:' . json_encode($params) . ',response:' . $response->getBody() . ',code' . $response->getStatusCode());

            $hmac = $body['hmac'];
            unset($body['hmac']);

            $sign = JoinPayUniService::sign($body);

            // hmac 可能为大写，而 sign 为小写， 所以都转为小写比较
            if (strtolower($sign) != strtolower($hmac)) {
                $return['msg'] = Helper::trans('join-pay-uni-service.request.sign-verify-fail');
                $return['code'] = 501;
                $return['data'] = ['body' => $resBody, 'status_code' => $response->getStatusCode(), 'sign' => $sign];
                return $return;
            }
            $return['state'] = true;
            $return['msg'] = Helper::trans('join-pay-uni-service.request.success');
            $return['code'] = 200;
            $return['data'] = ['body' => $resBody, 'status_code' => $response->getStatusCode(), 'sign' => $sign];
            return $return;
        } catch (\Throwable  $exception) {
            $return['msg'] = Helper::trans('join-pay-uni-service.request.exception-occurred') . $exception->getMessage();
            $return['code'] = 550;
            $return['data'] = ['url' => $url, 'params' => $params, 'trace' => $exception->getTraceAsString(), 'message' => $exception->getMessage()];
            return $return;
        }
    }
}
