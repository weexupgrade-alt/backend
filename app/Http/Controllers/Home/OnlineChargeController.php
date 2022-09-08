<?php

namespace App\Http\Controllers\Home;

use App\AccountChargeOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\Notify\NotifyServer;
use App\Services\Payment\JoinPayBankService;
use App\Services\Payment\JoinPayGatewayService;
use App\Services\Payment\JoinPayUniService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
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
    public function index()
    {
        return view('home.online-charge.form');
    }

    public function create(Request $request)
    {
        $this->validate($request, [
            'amount' => 'required|numeric|min:1|max:1000000',
            'payment' => [
                Rule::in(['paypal', 'joinpay-union', 'joinpay-wechat'])
            ]
        ]);

        $amount = $request->input('amount');
        $payment = $request->input('payment');
        $bank = $request->input('bank');
        if ($payment == 'joinpay-union' && empty($bank)){
            throw new LogicException('请选择银行', 400);
        }

        if ($payment == 'paypal') {
            return $this->requestPaypalPayment($amount);
        }

        if ($payment == 'joinpay-union' || $payment == 'joinpay-wechat') {
            $frpCode = ($payment == 'joinpay-union') ? JoinPayUniService::FRP_CODE_UNION : JoinPayUniService::FRP_CODE_WEIXIN;
            return $this->requestJoinpayPayment($amount, $frpCode,$bank);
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

    public function joinpayCallback(Request $request)
    {
        $url = Helper::frontendUrl();
        $params = $request->all();
        \Log::info('----> joinpay callback' . json_encode($params));

        $hmac = $params['hmac'];

        unset($params['hmac']);

        // URL decode 每个参数
        $params = array_map(function ($item) {
            return urldecode($item);
        }, $params);

        if (!empty($params['r6_FrpCode'])) {
            $sign = JoinPayUniService::sign($params);
        } else {
            $sign = JoinPayGatewayService::sign($params);
        }

        if ($sign != $hmac) {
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
                        'currency' => 'USD',
                        'payment' => 'joinpay',
                        'user_id' => $data[1],
                        'payment_id' => $orderNumber,
                        'meta' => $params
                    ]);

                    $order->save();
                    $order->pay();
                }

                if ($request->method() == 'GET' && \Auth::user()) {
                    return redirect()->to($url . route('home.online-charge.index', [], false));
                }
                return 'success';
            });
        } catch (\Exception $exception) {
            $message = $exception->getMessage();
            \Log::error('joinpay exception: ' . json_encode($params) . ' message : ' . $message);
            NotifyServer::sendError('joinpay callback exception: ' . json_encode($params) . ' message : ' . $message);

            return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
        }
    }

    public function paypalCallback(Request $request)
    {
        $url = Helper::frontendUrl();

        $paymentId = $request->input('paymentId');
        $payerId = $request->input('PayerID');
        $userId = $request->input('u');

        $apiContext = app('paypal_api');

        $payment = Payment::get($paymentId, $apiContext);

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
                    $accountChargeOrder->pay();
                }
            });

            return redirect()->to($url . route('home.online-charge.index', ['message' => '充值成功'], false));
        } catch (PayPalConnectionException $exception) {
            $message = $exception->getMessage();
            $data = $exception->getData();
            \Log::error('paypal exception: ' . $data . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId);
            NotifyServer::sendError('paypalCallback exception: ' . $data . ' PaymentId : ' . $paymentId . ' PayerId : ' . $payerId);

            return redirect()->to($url . route('home.online-charge.index', ['message' => $message], false));
        }
    }

    protected function requestJoinpayPayment($amount, $frpCode, $bank="")
    {
        // 微信支付的逻辑
        if ($frpCode == JoinPayUniService::FRP_CODE_WEIXIN) {
            $params = JoinPayUniService::paramsWithSign($amount, \Auth::user()->id, $frpCode);
            $url = JoinPayUniService::ENDPOINT;

            try {
                $client = new Client();
                $response = $client->request('POST', $url, [
                    'form_params' => $params
                ]);

                $params = json_decode((string) $response->getBody(), true);
                $hmac = $params['hmac'];
                unset($params['hmac']);

                $sign = JoinPayUniService::sign($params, false);

                if ($sign != $hmac) {
                    // NotifyServer::sendError('requestJoinpayPayment sign exception, sign: ' . $sign . ', hmac: ' . $hmac);
                    // return response()->json(['message' => '签名验证失败，请重新提交'], 400);
                }

                \Log::info('---->' . (string) $response->getBody());
                return response()->json([
                    'qrcode' => $params['rd_Pic'],
                    'orderid' => $params['r2_OrderNo'],
                    'message' => '请求成功'
                ]);
            } catch (ClientException $exception) {
                NotifyServer::sendError('joinpay WEIXIN_NATIVE exception: ' . $exception->getMessage());
                return response()->json(['message' => $exception->getMessage()], 400);
            }
        } else {
            # 网银支付的逻辑
            $params = JoinPayBankService::paramsWithSign($amount, \Auth::user()->id,$bank);
            $url = JoinPayBankService::ENDPOINT;
            try {
                $client = new Client();
                $response = $client->request('POST', $url, [
                    'form_params' => $params
                ]);

                // todo : 处理响应并跳转到 joinpay 指定的收银地址

            } catch (ClientException $exception) {

//                NotifyServer::sendError('joinpay WEIXIN_NATIVE exception: ' . $exception->getMessage());
//                return response()->json(['message' => $exception->getMessage()], 400);
            }
        }
    }

    protected function requestPaypalPayment($charge_amount)
    {
        $apiContext = app('paypal_api');
        $apiContext->setConfig(array('http.CURLOPT_SSLVERSION' => CURL_SSLVERSION_TLSv1));

        $payper = new Payer();
        $payper->setPaymentMethod('paypal');

        $item = new Item();
        $item->setName('Charge')
            ->setCurrency('USD')
            ->setQuantity(1)
            ->setPrice($charge_amount);

        $itemList = new ItemList();
        $itemList->setItems([$item]);

        $amount = new Amount();
        $amount->setCurrency('USD')
            ->setTotal($charge_amount);

        $transaction = new Transaction();
        $transaction->setAmount($amount)
            ->setItemList($itemList)
            ->setDescription('charge zipto-' . \Auth::user()->id . ' balance');

        $redirectUrl = new RedirectUrls();
        $redirectUrl->setReturnUrl(route('home.online-charge.paypal-callback', ['u' => \Auth::user()->id]))->setCancelUrl(route('home.online-charge.index', ['u' => \Auth::user()->id]));

        $payment = new Payment();
        $payment->setIntent('sale')
            ->setPayer($payper)
            ->setRedirectUrls($redirectUrl)
            ->setTransactions([$transaction]);

        try {
            $payment->create($apiContext);
            $approval_url = $payment->getApprovalLink();
            return redirect()->away($approval_url);
        } catch (PayPalConnectionException $exception) {
            $data = $exception->getData();
            \Log::error('paypal exception: ' . $data);
            NotifyServer::sendError('paypal exception: ' . $data);
            throw new LogicException('PayPalConnectionException ' . $exception->getMessage());
        }
    }
}
