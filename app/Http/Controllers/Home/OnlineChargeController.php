<?php

namespace App\Http\Controllers\Home;

use App\ChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Home\OnlineChargeController\SearchRequest;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Business\Payment\JoinPayBankService;
use App\Services\Business\Payment\JoinPayUniService;
use App\Services\Business\Payment\PaymentService;
use App\Services\External\Payment\JoinPaySDK\exceptions\ExistPaidException;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use PayPal\Api\Amount;
use PayPal\Api\Item;
use PayPal\Api\ItemList;
use PayPal\Api\Payer;
use PayPal\Api\PaymentExecution;
use PayPal\Api\RedirectUrls;
use PayPal\Api\Transaction;
use PayPal\Exception\PayPalConnectionException;
use Throwable;

class OnlineChargeController extends Controller
{
    public const JOINPAY_UNION = "joinpay-union"; // 网银支付
    public const JOINPAY_WECHAT = "joinpay-wechat";
    public const JOINPAY_ALIPAY = "joinpay-alipay";
    public const PAYPAL = "paypal";

    /**
     * @desc 获取充值用户信息
     * @return JsonResponse
     */
    public function index()
    {
        return $this->response(['user' => Auth::user()]);
    }

    public function create(Request $request)
    {
        $this->validate($request, [
            'amount' => 'required|numeric|min:1|max:1000000',
            'payment' => [
                Rule::in([self::PAYPAL, self::JOINPAY_UNION, self::JOINPAY_WECHAT, self::JOINPAY_ALIPAY])
            ],
            'currency' => [ // 验证币种
                'required',
                Rule::in(Warehouse::getCurrencyList())
            ],
        ]);

        // 整理需要用到的参数
        $amount = $request->input('amount');
        $payment = $request->input('payment');
        $bank = $request->input('bank');
        $currency = $request->input('currency', Warehouse::CURRENCY_USD);
        if ($payment == self::JOINPAY_UNION && empty($bank)) {
            throw new LogicException(Helper::trans('home.online-charge.create.bank-required'), 400);
        }

        Helper::writeLog('payment', 'payment-create-param' . json_encode($request->all()));

        if ($payment == self::PAYPAL) {
            return $this->requestPaypalPayment($amount, $currency);
        } elseif ($payment == self::JOINPAY_WECHAT || $payment == self::JOINPAY_ALIPAY) {
            if (!config('payments.joinpay.wechat.enabled', true) && $payment == self::JOINPAY_WECHAT) {
                return $this->response([], Helper::trans('home.online-charge.create.maintenance'), 400);
            }
            if (!config('payments.joinpay.alipay.enabled', true) && $payment == self::JOINPAY_ALIPAY) {
                return $this->response([], Helper::trans('home.online-charge.create.maintenance'), 400);
            }
            return $this->requestJoinpay($amount, $currency, $payment);
        } else {
            return $this->requestJoinpayBank($amount, $bank, $currency);
        }
    }

    public function search(SearchRequest $request)
    {
        $orderNumber = $request->input('charge_order_id');
        $order = null;

        if ($orderNumber) {
            $order = ChargeOrder::query()->where([
                'charge_order_id' => $orderNumber,
                'user_id' => \auth()->id()
            ])->first();
        }

        if (!$orderNumber || !$order) {
            return $this->response([], Helper::trans('home.online-charge.search.invalid-params'), 400);
        }
        $resData = [
            'charge_order_id' => $order->charge_order_id,
            'user_id' => $order->user_id,
            'amount' => $order->amount,
            'pay_state' => $order->pay_state,
        ];
        switch ($order->pay_state) {
            case PaymentService::PAY_STATE_UNPAID:
                return $this->response($resData, Helper::trans('home.online-charge.search.waiting-callback'));
            case PaymentService::PAY_STATE_PAID:
                return $this->response($resData, Helper::trans('home.online-charge.search.payment-success'));
            default:
                return $this->response($resData, Helper::trans('home.online-charge.search.payment-failed'));
        }
    }

    /**
     * 微信/支付宝 支付的回调
     * @param Request $request
     * @return Application|ResponseFactory|RedirectResponse|Response|string
     */
    public function joinpayCallback(Request $request)
    {
        if (!config('payments.joinpay.wechat.enabled', true) && !config('payments.joinpay.alipay.enabled', true)) {
            return response('false');
        }

        $url = Helper::frontendUrl();
        $params = $request->all();

        Helper::writeLog('payment', $params['rc_BankCode'] . '-callback: ' . json_encode($params));

        $hmac = $params['hmac'];

        unset($params['hmac']);
        unset($params['s']);

        // URL decode 每个参数
        $params = array_map(function ($item) {
            return urldecode($item);
        }, $params);

        $sign = JoinPayUniService::sign($params);

        if (strtolower($sign) != strtolower($hmac)) {
            NotifyServer::sendError('joinpayCallback sign exception, sign: ' . $sign . ', hmac: ' . $hmac, [
                Feishu::TAG_RECHARGE
            ], Feishu::LEVEL_ERROR);
            Helper::writeLog('payment', $params['rc_BankCode'] . '-callback-sign-error: ' . $sign . ', hmac: ' . $hmac);
            return response('false');
        }

        // 没有status返回false，不返回success 汇聚会持续回调
        if (!isset($params['r6_Status'])) {
            Helper::writeLog('payment', $params['rc_BankCode'] . '-callback-no-r6_Status : ' . json_encode($params));
            return response('false');
        }
        // @codingStandardsIgnoreLine
        $messageCode = '错误支付';
        switch ($params['rc_BankCode']) {
            case JoinPayUniService::FRP_CODE_WEIXIN:
                // @codingStandardsIgnoreLine
                $messageCode = '微信支付';
                break;
            case JoinPayUniService::FRP_CODE_ALIPAY:
                // @codingStandardsIgnoreLine
                $messageCode = '支付宝支付';
                break;
        }
        // 非100状态码也会返回success
        // 官方文档地址：https://www.joinpay.com/open-platform/pages/document.html?apiName=%E8%81%9A%E5%90%88%E6%94%AF%E4%BB%98&id=6
        if ($params['r6_Status'] == '100') {
            //r6_Status=100才为支付成功
            try {
                $orderNumber = $params['r2_OrderNo'];
                // @codingStandardsIgnoreLine
                $remark = "joinpay: " . $messageCode . "，订单号: " . $orderNumber;
                $paymentService = new PaymentService(PaymentService::JOINPAY_NAME);
                $paymentService->callbackChargeSuccess($orderNumber, $orderNumber, $params, $remark);
                if ($request->method() == 'GET' && \Auth::user()) {
                    return redirect()->to($url . route('home.online-charge.index', [], false));
                }
            } catch (Throwable $exception) {
                $message = $exception->getMessage();
                $level = Feishu::LEVEL_CRITICAL;
                //如果重复回调的 如果是有记录 但是已经支付成功或已支付失败的就推info
                if ($exception instanceof ExistPaidException) {
                    $level = Feishu::LEVEL_INFO;
                }
                Log::error('joinpay exception: ' . json_encode($params) . ' message : ' . $message);
                Helper::writeLog('payment', $params['rc_BankCode'] . '-callback-error: ' . json_encode($params) . ' message : ' . $message);
                NotifyServer::sendError('joinpay callback exception: ' . json_encode($params) . ' message : ' . $message, [
                    Feishu::TAG_RECHARGE
                ], $level);
                return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
            }
        } else {
            //非100状态直接标识充值记录状态为失败
            Helper::writeLog('payment', $params['rc_BankCode'] . '-callback-r6_Status : ' . json_encode($params) . ',r6_Status!=100');
            try {
                $orderNumber = $params['r2_OrderNo'];
                $paymentService = new PaymentService(PaymentService::JOINPAY_NAME);
                $paymentService->callbackChargeFailed($orderNumber, $orderNumber, $params);
            } catch (Throwable $exception) {
                $message = $exception->getMessage();
                $level = Feishu::LEVEL_CRITICAL;
                //如果重复回调的 如果是有记录 但是已经支付成功或已支付失败的就推info
                if ($exception instanceof ExistPaidException) {
                    $level = Feishu::LEVEL_INFO;
                }
                Log::error('joinpay exception: ' . json_encode($params) . ' message : ' . $message);
                Helper::writeLog('payment', $params['rc_BankCode'] . '--callback-error: ' . json_encode($params) . ' message : ' . $message);
                NotifyServer::sendError('joinpay callback exception: ' . json_encode($params) . ' message : ' . $message, [
                    Feishu::TAG_RECHARGE
                ], $level);
                return response('false');
            }
        }

        return 'success';
    }

    /**
     * 网银支付回调
     */
    public function joinpayCallbackBank(Request $request)
    {
        $params = $request->all();
        Helper::writeLog('payment', 'joinpay-callback-bank: ' . json_encode($params));
        return JoinPayBankService::joinpayCallback($request);
    }

    /**
     * paypal 支付回调
     * @param Request $request
     * @return \Illuminate\Http\RedirectResponse
     * @throws LogicException
     */
    public function paypalCallback(Request $request)
    {
        $params = $request->all();
        Helper::writeLog('payment', 'paypal-callback: ' . json_encode($params));

        $url = Helper::frontendUrl();

        $paymentId = $request->input('paymentId');
        $payerId = $request->input('PayerID');
        $userId = $request->input('u');
        $chargeOrderId = $request->input('id');

        $apiContext = app('paypal_api');

        $payment = app('PaypalPaymentFromPaymentId', [$paymentId, $apiContext]);

        $execution = new PaymentExecution();
        $execution->setPayerId($payerId);

        try {
            $result = $payment->execute($execution, $apiContext);
            if ($result->getState() == 'approved') {
                $orderNumber = $payment->getId();
                // @codingStandardsIgnoreLine
                $remark = "paypal: 订单号: " . $orderNumber;
                $paymentService = new PaymentService(PaymentService::PAYPAY_NAME);
                $paymentService->callbackChargeSuccess($chargeOrderId, $orderNumber, $payment->toArray(), $remark);
            }

            return redirect()->to($url . route('home.online-charge.index', ['message' => Helper::trans('home.online-charge.charge-success')], false));
        } catch (PayPalConnectionException | Throwable $exception) {
            $message = $exception->getMessage();
            $level = Feishu::LEVEL_CRITICAL;
            //如果重复回调的 如果是有记录 但是已经支付成功或已支付失败的就推info
            if ($exception instanceof ExistPaidException) {
                $level = Feishu::LEVEL_INFO;
            }
            $data = $exception instanceof PayPalConnectionException ? $exception->getData() : "";
            Helper::writeLog('paypal', 'paypal exception: data: ' . $data . 'message:' . $message . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId);
            NotifyServer::sendError('paypalCallback exception: ' . $data . 'message:' . $message . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId, [
                Feishu::TAG_RECHARGE
            ], $level);

            return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
        }
    }

    /**
     * 微信/支付宝 支付的逻辑,
     * 新增币种参数，根据币种来拿取汇率
     * @param $amount
     * @param string $currency 币种参数
     * @param string $type 支付类型
     * @return JsonResponse
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    protected function requestJoinpay($amount, $currency, string $type)
    {
        /** @var User $user */
        $user = Auth::user();
        list($paymentService, $params) = JoinPayUniService::paramsWithSign($amount, $user->id, $type, $currency);
        Helper::writeLog('payment', $type . '-param: ' . json_encode($params));

        try {
            $client = new Client();
            $response = $client->request('POST', JoinPayUniService::URL_PAY_ENDPOINT, [
                'form_params' => $params
            ]);

            $params = json_decode((string)$response->getBody(), true);
            Helper::writeLog('payment', $type . '-response: ' . $response->getBody());

            $hmac = $params['hmac'];
            unset($params['hmac']);

            $sign = JoinPayUniService::sign($params);

            if (strtolower($sign) != strtolower($hmac)) { // hmac 可能为大写，而 sign 为小写， 所以都转为小写比较
                NotifyServer::sendError('requestJoinpayPayment sign exception, sign: ' . $sign . ', hmac: ' . $hmac, [
                    Feishu::TAG_RECHARGE
                ], Feishu::LEVEL_CRITICAL);
                Helper::writeLog('payment', $type . '-response-sign-err, sign:' . $sign . ', hmac: ' . $hmac);
                return response()->json(['message' => Helper::trans('home.online-charge.sign-verify-failed')], 400);
            }

            $paymentService->saveUnpaidChargeData($user->id, $amount, $currency);

            return response()->json([
                'qrcode' => $params['rd_Pic'],
                'orderid' => $params['r2_OrderNo'],
                'message' => Helper::trans('home.online-charge.request-success')
            ]);
        } catch (ClientException  $exception) {
            NotifyServer::sendError($type . ' NATIVE exception: ' . $exception->getMessage(), [
                Feishu::TAG_RECHARGE
            ], Feishu::LEVEL_CRITICAL);
            Helper::writeLog('payment', $type . '-exception' . $exception->getMessage());
            return response()->json(['message' => $exception->getMessage()], 400);
        }
    }

    // 网银支付的逻辑
    protected function requestJoinpayBank($amount, $bank, $currency)
    {
        /** @var User $user */
        $user = \Auth::user();
        list($paymentService, $html) = JoinPayBankService::requestJoinPay($amount, $user->id, $bank, $currency);
        // 如果是 json，则是参数有问题，记录日志，并且返回错误信息
        if (Helper::is_json($html)) {
            $data = json_decode($html, true);
            Helper::writeLog('payment', 'joinpay-bank-error: ' . json_encode($data));
            NotifyServer::sendError('joinpay bank error: ' . json_encode($data), [
                Feishu::TAG_RECHARGE
            ], Feishu::LEVEL_CRITICAL);
            return response()->json(['message' => $data['biz_msg']], 400);
        }
        $paymentService->saveUnpaidChargeData($user->id, $amount, $currency);
        return $html;
    }

    /**
     * paypal 支付逻辑
     * @param $charge_amount
     * @param $currency
     * @return RedirectResponse
     * @throws LogicException
     */
    protected function requestPaypalPayment($charge_amount, $currency)
    {
        $paymentService = new PaymentService(PaymentService::PAYPAY_NAME);
        /** @var User $user */
        $user = \Auth::user();
        $apiContext = app('paypal_api');
        $apiContext->setConfig(array('http.CURLOPT_SSLVERSION' => CURL_SSLVERSION_TLSv1));

        $payper = new Payer();
        $payper->setPaymentMethod('paypal');

        $item = new Item();
        $item->setName('Charge')
            ->setCurrency($currency)
            ->setQuantity(1)
            ->setPrice($charge_amount);

        $itemList = new ItemList();
        $itemList->setItems([$item]);

        $amount = new Amount();
        $amount->setCurrency($currency)
            ->setTotal($charge_amount);

        $transaction = new Transaction();
        $transaction->setAmount($amount)
            ->setItemList($itemList)
            ->setDescription('charge zipto-' . $user->id . ' balance');

        $chargeOrderId = $paymentService->getChargeOrderId($user->id);
        $returnUrl = route('home.online-charge.paypal-callback', [
            'u' => $user->id,
            'id' => $chargeOrderId
        ]);
        $cancelUrl = route('home.online-charge.index', [
            'u' => $user->id,
            'id' => $chargeOrderId
        ]);
        $redirectUrl = new RedirectUrls();
        $redirectUrl->setReturnUrl($returnUrl)->setCancelUrl($cancelUrl);

        $payment = app('PaypalPayment');
        $payment->setIntent('sale')
            ->setPayer($payper)
            ->setRedirectUrls($redirectUrl)
            ->setTransactions([$transaction]);

        try {
            $payment->create($apiContext);
            $approval_url = $payment->getApprovalLink();
            $paymentService->saveUnpaidChargeData($user->id, $charge_amount, $currency);
            return redirect()->away($approval_url);
        } catch (PayPalConnectionException $exception) {
            $info = [
                'data' => $exception->getData(),
                'message' => $exception->getMessage(),
            ];
            Helper::writeLog('paypal', 'paypal exception: ' . json_encode($info));
            NotifyServer::sendError('paypal exception: ' . json_encode($info), [
                Feishu::TAG_RECHARGE
            ], Feishu::LEVEL_CRITICAL);
            throw new LogicException(Helper::trans('home.online-charge.request-paypal-payment.paypal-connection-error', ['message' => $exception->getMessage()]));
        }
    }
}
