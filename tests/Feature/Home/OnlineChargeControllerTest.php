<?php

namespace Tests\Feature\Home;

use App\AccountChargeOrder;
use App\Exceptions\LogicException;
use App\Services\Payment\JoinPayUniService;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use PayPal\Exception\PayPalConnectionException;
use Tests\FeatureTestCase;

/**
 *
 */
class OnlineChargeControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    private function mockPaypalPayment()
    {
        $this->mock('PaypalPayment', function ($mock) {
            $mock->shouldReceive('setPayer')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setIntent')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setRedirectUrls')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setTransactions')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('create')->withAnyArgs();
            $mock->shouldReceive('getApprovalLink')->withAnyArgs()->andReturn("www.baidu.com");
        });
    }

    /**
     * @group onlinecharge
     * @return void
     */
    public function testPaypalSuccess()
    {
        $this->mockPaypalPayment();
        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'paypal', 'currency' => Warehouse::CURRENCY_USD]
        );
        $response->assertStatus(302);
        $checkCount = AccountChargeOrder::query()->where(['payment' => 'paypay', 'pay_state' => 'unpaid'])->count();
        $this->assertEquals($checkCount, 1);
    }

    /**
     * @group onlinecharge
     * @return void
     */
    public function testJoinpayWechatSuccess()
    {
        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'joinpay-wechat', 'currency' => Warehouse::CURRENCY_USD]
        );
        if (!config('payments.joinpay.wechat.enabled', true)) {
            $response->assertStatus(400);
        } else {
            $response->assertStatus(200);
            $checkCount = AccountChargeOrder::query()->where(['payment' => 'joinpay', 'pay_state' => 'unpaid'])->count();
            $this->assertEquals($checkCount, 1);
        }
    }

    /**
     * @group onlinecharge
     * @return void
     */
    public function testJoinpayUnionSuccess()
    {
        $storage_path = storage_path('logs/payment.log');
        file_put_contents($storage_path, "");
        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 4201.15, 'payment' => 'joinpay-union', 'currency' => Warehouse::CURRENCY_USD, 'bank' => 'BOC_NET_B2C']
        );
        $response->assertStatus(200);
        $checkCount = AccountChargeOrder::query()->where(['payment' => 'joinpay', 'pay_state' => 'unpaid'])->count();
        $this->assertFileExists($storage_path);
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("80000|4201.15|USD", $log);
        $this->assertEquals($checkCount, 1);
    }

    /**
     * paypay 回调通知验证
     * @group onlinecharge
     * @return void
     */
    public function testPaypalCallback()
    {
        // 先清空日志
        $storage_path = storage_path('logs/paypal.log');
        file_put_contents($storage_path, "");
        //回调通知
        $this->mockPaypalPayment();
        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'paypal', 'currency' => Warehouse::CURRENCY_USD]
        );
        $response->assertStatus(302);
        $accountChargeOrder = AccountChargeOrder::query()->where([
            'payment' => 'paypay',
            'pay_state' => 'unpaid',
            'user_id' => $this->user->id,
        ])->first();
        $this->assertNotNull($accountChargeOrder);
        $payment = \Mockery::mock('PaypalPaymentFromPaymentId');
        $paymentExecuteReturn = new class {
            public function getState()
            {
                return 'approved';
            }
        };
        $paymentId = 'EC-6AN42713MW579041T';
        $payment->shouldReceive('execute')->withAnyArgs()->andReturn($paymentExecuteReturn);
        $payment->shouldReceive('getId')->withAnyArgs()->andReturn($paymentId);
        $payment->shouldReceive('toArray')->withAnyArgs()->andReturn([]);

        $this->app->bind('PaypalPaymentFromPaymentId', function () use ($payment) {
            return $payment;
        });
        //登出
        auth()->logout();
        $response = $this->get(route('home.online-charge.paypal-callback', [
            'paymentId' => $paymentId, 'PayerID' => 2, 'u' => 3, 'id' => $accountChargeOrder->charge_order_id
        ]));
        $response->assertStatus(302);
        $accountChargeOrder = AccountChargeOrder::query()->where([
            'payment' => 'paypay',
            'pay_state' => 'paid',
            'charge_order_id' => $accountChargeOrder->charge_order_id,
            'payment_id' => $paymentId,
            'user_id' => $this->user->id,
        ])->first();
        $this->assertNotNull($accountChargeOrder);
        $this->assertEquals($accountChargeOrder->payment_id, $paymentId);

        //再请求一次
        $response = $this->get(route('home.online-charge.paypal-callback', [
            'paymentId' => $paymentId, 'PayerID' => 2, 'u' => 3, 'id' => $accountChargeOrder->charge_order_id
        ]));
        $response->assertStatus(302);
        // 断言有日志记录
        $storage_path = storage_path('logs/paypal.log');
        $this->assertFileExists($storage_path);
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("已支付成功，重复回调或调用", $log);
    }

    /**
     * joinpay-wechat 回调通知验证
     * @group onlinecharge
     * @return void
     */
    public function testJoinpayCallbackWebchat()
    {
        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'joinpay-wechat', 'currency' => Warehouse::CURRENCY_USD]
        );
        if (!config('payments.joinpay.wechat.enabled', true)) {
            $response->assertStatus(400);
        } else {
            // 先清空日志
            $storage_path = storage_path('logs/payment.log');
            file_put_contents($storage_path, "");

            $response->assertStatus(200);
            $accountChargeOrder = AccountChargeOrder::query()->where([
                'payment' => 'joinpay',
                'pay_state' => 'unpaid',
                'user_id' => $this->user->id,
            ])->first();
            $this->assertNotNull($accountChargeOrder);

            $params = [
                "r1_MerchantNo" => "888106900005727",
                "r2_OrderNo" => $accountChargeOrder->charge_order_id,
                "r3_Amount" => "57.35",
                "r4_Cur" => "1",
                "r5_Mp" => "8%7C82639%7CUSD",
                "r6_Status" => "100",
                "r7_TrxNo" => "100223112505822919",
                "r8_BankOrderNo" => "100223112505822919",
                "r9_BankTrxNo" => "4200001979202311253785538421",
                "ra_PayTime" => "2023-11-25+21%3A07%3A18",
                "rb_DealTime" => "2023-11-25+21%3A07%3A18",
                "rc_BankCode" => "WEIXIN_NATIVE",
            ];
            $signParams = array_map(function ($item) {
                return urldecode($item);
            }, $params);
            $params['hmac'] = JoinPayUniService::sign($signParams);

            $publickey = $this->getFunctionMock('App\Services\Payment', 'md5');
            $publickey->expects($this->any())->willReturn($params['hmac']);
            //登出
            auth()->logout();
            $response = $this->get(route('home.online-charge.joinpay-callback', $params));
            $response->assertStatus(200);
            $response->assertSeeText('success');
            $accountChargeOrder = AccountChargeOrder::query()->where([
                'payment' => 'joinpay',
                'pay_state' => 'paid',
                'user_id' => $this->user->id,
                'charge_order_id' => $accountChargeOrder->charge_order_id,
                'payment_id' => $accountChargeOrder->charge_order_id,
            ])->first();
            $this->assertNotNull($accountChargeOrder);

            //再请求一次
            $response = $this->get(route('home.online-charge.joinpay-callback', $params));
            $response->assertStatus(302);
            // 断言有日志记录
            $storage_path = storage_path('logs/payment.log');
            $this->assertFileExists($storage_path);
            $log = file_get_contents($storage_path);
            $this->assertStringContainsString("未支付状态的充值记录不存在", $log);
        }
    }

    /**
     * joinpay-bank 回调通知验证
     * @group onlinecharge
     * @return void
     */
    public function testJoinpayCallbackBank()
    {
        // 先清空日志
        $storage_path = storage_path('logs/payment.log');
        file_put_contents($storage_path, "");

        $publickey = $this->getFunctionMock('App\Services\Payment\JoinPaySDK\utils', 'openssl_get_publickey');
        $publickey->expects($this->any())->willReturn("eyJiaXpfY29kZSI6IkpTMDAwMDAwIg==");
        $verify = $this->getFunctionMock('App\Services\Payment\JoinPaySDK\utils', 'openssl_verify');
        $verify->expects($this->any())->willReturn(1);

        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'joinpay-union', 'currency' => Warehouse::CURRENCY_USD, 'bank' => 'BOC_NET_B2C']
        );
        $response->assertStatus(200);
        $accountChargeOrder = AccountChargeOrder::query()->where([
            'payment' => 'joinpay',
            'pay_state' => 'unpaid',
            'user_id' => $this->user->id,
        ])->first();
        $this->assertNotNull($accountChargeOrder);

        $data = [
            "bank_code" => "BOC",
            "bank_trx_no" => "190000000060906859_0",
            "callback_param" => "",
            "mch_order_no" => $accountChargeOrder->charge_order_id,
            "order_amount" => 73.27,
            "order_status" => "P1000",
            "pay_success_time" => "2023-09-27 10:15:41",
            "product_type" => "NET_B2C"
        ];
        $params = [
            "sign" => "f2aAmkNakGVIS0wgesNd",
            'data' => json_encode($data),
        ];

        //登出
        auth()->logout();
        $response = $this->post(route('home.online-charge.joinpay-callback-bank', $params));
        $response->assertStatus(200);
        $response->assertSeeText('success');
        $accountChargeOrder = AccountChargeOrder::query()->where([
            'payment' => 'joinpay',
            'pay_state' => 'paid',
            'user_id' => $this->user->id,
            'charge_order_id' => $accountChargeOrder->charge_order_id,
            'payment_id' => $accountChargeOrder->charge_order_id,
        ])->first();
        $this->assertNotNull($accountChargeOrder);

        //再请求一次
        $response = $this->post(route('home.online-charge.joinpay-callback-bank', $params));
        $response->assertStatus(200);
        $response->assertSeeText('error');
        // 断言有日志记录
        $storage_path = storage_path('logs/payment.log');
        $this->assertFileExists($storage_path);
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("已支付成功，重复回调或调用", $log);
    }

    /**
     * 测试请求 paypal 异常
     * @group onlinecharge
     */
    public function testRequestPaypalPaymentException()
    {
        $this->withoutExceptionHandling();

        $this->mock('PaypalPayment', function ($mock) {
            $mock->shouldReceive('setPayer')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setIntent')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setRedirectUrls')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setTransactions')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('getApprovalLink')->withAnyArgs();
            $mock->shouldReceive('create')->andThrow(new PayPalConnectionException('url', 'Connection error', 500));
        });

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('PayPalConnectionException Connection error');

        $response = $this->signIn($this->user)->post(
            route('home.online-charge.create'),
            ['amount' => 100, 'payment' => 'paypal', 'currency' => Warehouse::CURRENCY_USD]
        );
        $response->assertStatus(500);
        // 断言有日志记录
        $storage_path = storage_path('logs/paypal.log');
        $this->assertFileExists($storage_path);
        // 断言 日志有 data 和 message ,和 Connection error
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("data", $log);
        $this->assertStringContainsString("message", $log);
        $this->assertStringContainsString("Connection error", $log);
    }


    /**
     * 测试 paypal 回调异常
     * @group onlinecharge
     */
    public function testCallbackPaypalPaymentException()
    {
        $this->withoutExceptionHandling();
        // 先清空日志
        $storage_path = storage_path('logs/paypal.log');
        file_put_contents($storage_path, "");

        $payment = \Mockery::mock('PaypalPaymentFromPaymentId');
        $payment->shouldReceive('execute')->andThrow(new PayPalConnectionException('url', 'Connection error', 500));

        // note: 必须在这里把 payment 出来的 payment 对象放到容器中
        // 否则，当正常生成 payment 对象时，就会去请求 paypal 接口，获得404错误
        $this->app->bind('PaypalPaymentFromPaymentId', function () use ($payment) {
            return $payment;
        });

        $this->signIn($this->user)->get(route('home.online-charge.paypal-callback', [
            'paymentId' => "EC-6AN42713MW579040T", 'PayerID' => 2, 'u' => 3
        ]));
        // 断言 日志有 data 和 message ,和 Connection error
        $log = file_get_contents($storage_path);
        $this->assertStringContainsString("data", $log);
        $this->assertStringContainsString("message", $log);
        $this->assertStringContainsString("Connection error", $log);
    }
}
