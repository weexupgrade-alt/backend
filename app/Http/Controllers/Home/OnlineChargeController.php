<?php

namespace App\Http\Controllers\Home;

use App\AccountChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Notify\NotifyServer;
use App\Services\Payment\JoinPayBankService;
use App\Services\Payment\JoinPayUniService;
use App\User;
use App\Warehouse;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use PayPal\Api\Amount;
use PayPal\Api\Item;
use PayPal\Api\ItemList;
use PayPal\Api\Payer;
use PayPal\Api\Payment;
use PayPal\Api\PaymentExecution;
use PayPal\Api\RedirectUrls;
use PayPal\Api\Transaction;
use PayPal\Exception\PayPalConnectionException;

class OnlineChargeController extends Controller
{
    public const JOINPAY_UNION = "joinpay-union"; // 网银支付
    public const JOINPAY_WECHAT = "joinpay-wechat";
    public const PAYPAL = "paypal";

    public function index()
    {
        return view('home.online-charge.form');
    }

    public function create(Request $request)
    {
        $this->validate($request, [
            'amount' => 'required|numeric|min:1|max:1000000',
            'payment' => [
                Rule::in([self::PAYPAL, self::JOINPAY_UNION, self::JOINPAY_WECHAT])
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
            throw new LogicException('请选择银行', 400);
        }

        Helper::writeLog('payment', 'payment-create-param' . json_encode($request->all()));

        if ($payment == self::PAYPAL) {
            return $this->requestPaypalPayment($amount, $currency);
        } elseif ($payment == self::JOINPAY_WECHAT) {
            return $this->requestJoinpayWechat($amount, $currency);
        } else {
            return $this->requestJoinpayBank($amount, $bank, $currency);
        }
    }

    public function search(Request $request)
    {
        $orderNumber = $request->input('paymentId');
        $order = null;

        if ($orderNumber) {
            $order = AccountChargeOrder::query()->where('payment_id', $orderNumber)->first();
        }

        if (!$orderNumber || !$order) {
            return response()->json(['message' => '等待回调', 'result' => 'pending']);
        }

        return response()->json(['message' => '支付成功', 'result' => 'success']);
    }

    /**
     * 微信支付的回调
     * @param Request $request
     * @return Application|ResponseFactory|RedirectResponse|Response|string
     */
    public function joinpayCallback(Request $request)
    {
        $url = Helper::frontendUrl();
        $params = $request->all();

        Helper::writeLog('payment', 'joinpay-callback-wechat: ' . json_encode($params));

        $hmac = $params['hmac'];

        unset($params['hmac']);

        // URL decode 每个参数
        $params = array_map(function ($item) {
            return urldecode($item);
        }, $params);

        $sign = JoinPayUniService::sign($params);

        if (strtolower($sign) != strtolower($hmac)) {
            NotifyServer::sendError('joinpayCallback sign exception, sign: ' . $sign . ', hmac: ' . $hmac);
            return response('false');
        }

        try {
            \DB::transaction(function () use ($params, $request, $url) {
                $orderNumber = $params['r2_OrderNo'];

                $order = AccountChargeOrder::query()
                    ->where('payment_id', $orderNumber)
                    ->lockForUpdate()
                    ->first();

                $data = explode('|', $params['r5_Mp']);

                if (is_null($order)) {
                    $order = new AccountChargeOrder([
                        'amount' => $data[0],
                        'currency' => $data[2],
                        'payment' => 'joinpay',
                        'user_id' => $data[1],
                        'payment_id' => $orderNumber,
                        'meta' => $params
                    ]);

                    $order->save();
                    $order->pay("joinpay: 微信支付，订单号: " . $orderNumber);
                }
                if ($request->method() == 'GET' && \Auth::user()) {
                    return redirect()->to($url . route('home.online-charge.index', [], false));
                }
            });
        } catch (\Exception $exception) {
            $message = $exception->getMessage();
            \Log::error('joinpay exception: ' . json_encode($params) . ' message : ' . $message);
            NotifyServer::sendError('joinpay callback exception: ' . json_encode($params) . ' message : ' . $message);
            return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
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

        $url = Helper::frontendUrl();

        $paymentId = $request->input('paymentId');
        $payerId = $request->input('PayerID');
        $userId = $request->input('u');

        $apiContext = app('paypal_api');

        $payment = app('PaypalPaymentFromPaymentId', [$paymentId,$apiContext]);

        $execution = new PaymentExecution();
        $execution->setPayerId($payerId);

        try {
            \DB::transaction(function () use ($payment, $execution, $apiContext, $userId) {
                $result = $payment->execute($execution, $apiContext);
                if ($result->getState() == 'approved') {
                    $amount = $payment->getTransactions()[0]->getAmount()->getTotal();
                    $currency = $payment->getTransactions()[0]->getAmount()->getCurrency();

                    $accountChargeOrder = new AccountChargeOrder([
                        'amount' => $amount,
                        'currency' => $currency,
                        'payment' => 'paypal',
                        'user_id' => $userId ?: \Auth::user()->id,
                        'payment_id' => $payment->getId(),
                        'meta' => $payment->toArray()
                    ]);

                    $accountChargeOrder->save();
                    $accountChargeOrder->pay("paypal: 订单号: " . $payment->getId());
                }
            });

            return redirect()->to($url . route('home.online-charge.index', ['message' => '充值成功'], false));
        } catch (PayPalConnectionException $exception) {
            $message = $exception->getMessage();
            $data = $exception->getData();
            Helper::writeLog('paypal', 'paypal exception: data: ' . $data . 'message:' . $message . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId);
            NotifyServer::sendError('paypalCallback exception: ' . $data . 'message:' . $message . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId);

            return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
        }
    }

    /**
     * 微信支付的逻辑,
     * 新增币种参数，根据币种来拿取汇率
     * @param $amount
     * @param string $currency 币种参数
     * @return \Illuminate\Http\JsonResponse
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    protected function requestJoinpayWechat($amount, $currency)
    {
        /** @var User $user */
        $user = Auth::user();
        $params = JoinPayUniService::paramsWithSign($amount, $user->id, $currency);
        Helper::writeLog('payment', 'joinpay-wechat-param: ' . json_encode($params));

        try {
            $client = new Client();
            $response = $client->request('POST', JoinPayUniService::ENDPOINT, [
                'form_params' => $params
            ]);

            $params = json_decode((string) $response->getBody(), true);

            Helper::writeLog('payment', 'joinpay-wechat-response: ' . $response->getBody());

            $hmac = $params['hmac'];
            unset($params['hmac']);
            unset($params['s']);

            $sign = JoinPayUniService::sign($params);

            if (strtolower($sign) != strtolower($hmac)) { // hmac 可能为大写，而 sign 为小写， 所以都转为小写比较
                NotifyServer::sendError('requestJoinpayPayment sign exception, sign: ' . $sign . ', hmac: ' . $hmac);
                Helper::writeLog('payment', 'joinpay-wechat-response-sign-err, sign:' . $sign . ', hmac: ' . $hmac);
                return response()->json(['message' => '签名验证失败，请重新提交'], 400);
            }

            return response()->json([
                'qrcode' => $params['rd_Pic'],
                'orderid' => $params['r2_OrderNo'],
                'message' => '请求成功'
            ]);
        } catch (ClientException $exception) {
            NotifyServer::sendError('joinpay WEIXIN_NATIVE exception: ' . $exception->getMessage());
            Helper::writeLog('payment', 'joinpay-wechat-exception' . $exception->getMessage());
            return response()->json(['message' => $exception->getMessage()], 400);
        }
    }

    // 网银支付的逻辑
    protected function requestJoinpayBank($amount, $bank, $currency)
    {
        $html = JoinPayBankService::requestJoinPay($amount, \Auth::user()->id, $bank, $currency);
        // 如果是 json，则是参数有问题，记录日志，并且返回错误信息
        if (Helper::is_json($html)) {
            $data = json_decode($html, true);
            Helper::writeLog('payment', 'joinpay-bank-error: ' . json_encode($data));
            NotifyServer::sendError('joinpay bank error: ' . json_encode($data));
            return response()->json(['message' => $data['biz_msg']], 400);
        }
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
            ->setDescription('charge zipto-' . \Auth::user()->id . ' balance');

        $redirectUrl = new RedirectUrls();
        $redirectUrl->setReturnUrl(route('home.online-charge.paypal-callback', ['u' => \Auth::user()->id]))->setCancelUrl(route('home.online-charge.index', ['u' => \Auth::user()->id]));

        $payment = app('PaypalPayment');
        $payment->setIntent('sale')
            ->setPayer($payper)
            ->setRedirectUrls($redirectUrl)
            ->setTransactions([$transaction]);

        try {
            $payment->create($apiContext);
            $approval_url = $payment->getApprovalLink();
            return redirect()->away($approval_url);
        } catch (PayPalConnectionException $exception) {
            $info = [
                'data' => $exception->getData(),
                'message' => $exception->getMessage(),
            ];
            Helper::writeLog('paypal', 'paypal exception: ' . json_encode($info));
            NotifyServer::sendError('paypal exception: ' . json_encode($info));
            throw new LogicException('PayPalConnectionException ' . $exception->getMessage());
        }
    }
}
