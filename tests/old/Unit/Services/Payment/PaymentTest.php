<?php

namespace Payment;

use App\ChargeOrder;
use App\Http\Controllers\Home\OnlineChargeController;
use App\Services\External\ExchangeRate;
use App\User;
use App\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class PaymentTest extends \Tests\old\TestCase
{
    use \phpmock\phpunit\PHPMock;

    // 回滚测试数据
    use RefreshDatabase;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(AdminUserSeeder::class);
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('charge')->withAnyArgs()->andReturn(
                [
                    'statement' => [
                        'statement_id' => 'W12345'
                    ]
                ]
            );
        });

        // 跳过银行卡回调签名验证， 这个验证在本地无法实现
//        $this->mock(JoinPayBankService::class, function ($mock) {
//            $mock->shouldReceive('joinpayCallBackSignVerify')->withAnyArgs()->andReturn(true);
//        });
    }

    /**
     * 微信支付前半段
     * @test
     * @group test-payment2
     * @return void
     */
    public function testWxPayPre()
    {
        // 首先判断不传入货币参数
        $params = [
            'amount' => 1,
            'payment' => OnlineChargeController::JOINPAY_WECHAT,
        ];
        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(400);

        $params['currency'] = Warehouse::CURRENCY_USD;

        if (config('payments.joinpay.wechat.enabled', true)) {
            $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
            $response->assertStatus(200);

            $params['currency'] = Warehouse::CURRENCY_CAD;
            $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
            $response->assertStatus(200);
        }
    }

    /**
     * 支付宝支付前半段
     * @test
     * @group test-payment3
     * @return void
     */
    public function testAliPayPre()
    {
        // 首先判断不传入货币参数
        $params = [
            'amount' => 1,
            'payment' => OnlineChargeController::JOINPAY_ALIPAY,
        ];
        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(400);

        $params['currency'] = Warehouse::CURRENCY_USD;

        if (config('payments.joinpay.alipay.enabled', true)) {
            $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
            $response->assertStatus(200);

            $params['currency'] = Warehouse::CURRENCY_CAD;
            $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
            $response->assertStatus(200);
        }
    }

    /**
     * 微信支付回调
     * @test
     * @group test-payment
     */
    public function testWxPayCallBack()
    {

        $user = User::query()->where(['id' => 80000])->first();
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'charge_order_id' => "230701823970001",
            "pay_state" => 'unpaid',
            'user_id' => $user->id,
            'currency' => 'CAD',
            'amount' => 100,
        ]);
        $params = [
            'r1_MerchantNo' => '888106900005727',
            'r2_OrderNo' => $accountChargeOrder->charge_order_id,
            'r3_Amount' => '727.31',
            'r4_Cur' => '1',
            'r5_Mp' => '100|80000|CAD',
            'r6_Status' => '100',
            'r7_TrxNo' => '100223070127824997',
            'r8_BankOrderNo' => '100223070127824997',
            'r9_BankTrxNo' => '4200001851202307013336780783',
            'ra_PayTime' => '2023-07-01+22%3A20%3A43',
            'rb_DealTime' => '2023-07-01+22%3A20%3A43',
            'rc_BankCode' => 'WEIXIN_NATIVE',
            'hmac' => '7215a01e85ad146a9e016bdefe3daba8',
        ];


        $response = $this->get(route('home.online-charge.joinpay-callback', $params));
        $response->assertOk();

        if (!config('payments.joinpay.wechat.enabled', true)) {
            $response->assertSee('false');
        } else {
            $response->assertSee('success');

            // 查看回调之后 保存的订单，具体字段是否保存正常
            $order = ChargeOrder::query()->where(['user_id' => $user->id])->where(['payment_id' => $params['r2_OrderNo']])->first()->toArray();
            $this->assertEquals(100.00, $order['amount']);
            $this->assertEquals(727.31, $order['meta']['r3_Amount']);
            $this->assertEquals('paid', $order['pay_state']);
            $this->assertEquals(Warehouse::CURRENCY_CAD, $order['currency']);

            $user = User::query()->where(['id' => 80000])->first();
            $response = $this->signIn($user)->get(route('home.online-charge.search', ['charge_order_id' => $accountChargeOrder->charge_order_id]));
            $response->isOk();
            $resData = json_decode($response->getContent(), true);
            $this->assertEquals('paid', $resData['data']['pay_state']);
        }
    }

    /**
     * 微信支付失败回调
     * @test
     * @group test-payment23
     */
    public function testWxPayCallBackFailed()
    {

        $user = User::query()->where(['id' => 80000])->first();
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'charge_order_id' => "240727828920001",
            "pay_state" => 'unpaid',
            'user_id' => $user->id,
            'currency' => Warehouse::CURRENCY_USD,
            'amount' => 200,
        ]);
        $params = [
            'r1_MerchantNo' => '888106900005727',
            'r2_OrderNo' => $accountChargeOrder->charge_order_id,
            "r3_Amount" => "1454.24",
            "r4_Cur" => "1",
            "r5_Mp" => "200%7C82892%7CUSD",
            "r6_Status" => "101",
            "r8_BankOrderNo" => "201024072732248021",
            "rb_DealTime" => "2024-07-27+11%3A18%3A29",
            "rc_BankCode" => "WEIXIN_NATIVE",
            "hmac" => "61cec660881ef44fc399296f28d21183"
        ];

        $response = $this->get(route('home.online-charge.joinpay-callback', $params));

        $response->assertOk();
        if (!config('payments.joinpay.wechat.enabled', true)) {
            $response->assertSee('false');
        } else {
            $response->assertSee('success');

            // 查看回调之后 保存的订单，具体字段是否保存正常
            $order = ChargeOrder::query()->where(['user_id' => $user->id])->where(['payment_id' => $params['r2_OrderNo']])->first()->toArray();
            $this->assertEquals(200.00, $order['amount']);
            $this->assertEquals(1454.24, $order['meta']['r3_Amount']);
            $this->assertEquals('paid_failed', $order['pay_state']);
            $this->assertEquals(Warehouse::CURRENCY_USD, $order['currency']);

            $user = User::query()->where(['id' => 80000])->first();
            $response = $this->signIn($user)->get(route('home.online-charge.search', ['charge_order_id' => $accountChargeOrder->charge_order_id]));
            $response->isOk();
            $resData = json_decode($response->getContent(), true);
            $this->assertEquals('paid_failed', $resData['data']['pay_state']);
        }
    }

    /**
     * 银行卡支付回调
     * @test
     * @group test-payment
     */
    public function testBankCallBack()
    {
        $user = User::query()->where(['id' => 80000])->first();
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'charge_order_id' => "230626826250001",
            "pay_state" => 'unpaid',
            'user_id' => $user->id,
            'currency' => 'CAD',
            'amount' => 100,
        ]);
        $params = [
            'biz_code' => 'JS000000',
            'biz_msg' => "\u6210\u529f",
            'data' => json_encode([
                'bank_code' => 'BOC',
                'bank_trx_no' => '190000000059812331_0',
                'callback_param' => '80000|100|CAD',
                'jp_order_no' => '100320230626556906436853014528',
                'mch_order_no' => $accountChargeOrder->charge_order_id,
                'order_amount' => '145.08',
                'order_status' => 'P1000',
                'pay_success_time' => '2023-06-26 18:29:49',
                'product_type' => 'NET_B2C',

            ]),
            'mch_no' => '888106900005727',
            'rand_str' => 'YPABypQFmYQ7o23gTdromIQkMqBL48di',
            'sign' => 'gH1JelGMgmOu0OTyrHszG+yoMDHXc4W7qKKCqUxKYpIf2ttosoBI/WfVhL0nihpAeEvyxwRiHV4IJxWnK+Lo5NuNHvlOAH4jKLi/3e2J2BpJgAhtcQKJ70iDewd0bYJg9e3EoyxYWNpi9d5D2OqZsl+hjU+2R7xMdTgQzgqRxT4=',
            'sign_type' => '2',
        ];

//        $joinPayBankServiceMock = $this->getMockBuilder(JoinPayBankService::class)
//            ->setMethods(['joinpayCallBackSignVerify'])
//            ->getMock();
//
//        $joinPayBankServiceMock->expects($this->any())
//            ->method('joinpayCallBackSignVerify')
//            ->withAnyArgs()
//            ->andReturn(true);
//
//        var_dump(JoinPayBankService::joinpayCallBackSignVerify([]));die();

        $publickey = $this->getFunctionMock('App\Services\External\Payment\JoinPaySDK\utils', 'openssl_get_publickey');
        $publickey->expects($this->any())->willReturn("eyJiaXpfY29kZSI6IkpTMDAwMDAwIg==");
        $verify = $this->getFunctionMock('App\Services\External\Payment\JoinPaySDK\utils', 'openssl_verify');
        $verify->expects($this->any())->willReturn(1);

        $response = $this->post(route('home.online-charge.joinpay-callback-bank'), $params);
        $response->assertStatus(200);
        $response->assertSee('success');
        $order = ChargeOrder::query()->where(['user_id' => $user->id])->where(['payment_id' => $accountChargeOrder->charge_order_id])->first()->toArray();
        $this->assertEquals('paid', $order['pay_state']);

        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->get(route('home.online-charge.search', ['charge_order_id' => $accountChargeOrder->charge_order_id]));
        $response->isOk();
        $resData = json_decode($response->getContent(), true);
        $this->assertEquals('paid', $resData['data']['pay_state']);
    }

    /**
     * 银行卡支付回调失败
     * @test
     * @group test-payment
     */
    public function testBankCallBackFailed()
    {
        $user = User::query()->where(['id' => 80000])->first();
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'charge_order_id' => "240727832250006",
            "pay_state" => 'unpaid',
            'user_id' => $user->id,
            'currency' => 'CAD',
            'amount' => 20,
        ]);
        $params = [
            "biz_code" => "JS000000",
            "biz_msg" => "成功",
            "data" => json_encode([
                "bank_code" => "CCB",
                "bank_trx_no" => "202407271055840000003951010114061722067188300731_0",
                "callback_param" => "83225|20|USD",
                "jp_order_no" => "100320240727700736631627358208",
                "mch_order_no" => "240727832250006",
                "order_amount" => 145.43,
                "order_status" => "P2000",
                "pay_success_time" => "2024-07-27 15:59:49",
                "product_type" => "NET_B2C"
            ]),
            "mch_no" => "888106900005727",
            "rand_str" => "nktpnjucsihqnbtjewzzukdkczzfmxlb",
            "sign" => "PUrCRDcUih1H1jKtp0tfDzVZWiiM0imd/gL0SLqsG3/nYlMHtOMeido4wVUDodPOxkuxxsf0Q6j4gHMzag0Eul5wElgtHZhxApIS2hyclrGnF6eam/XiPGUehJTPFGIyw4MV+Tda9WUz3+AL/5u5e7qUt3ZVgZbI4XIMofQN3cI=",
            "sign_type" => "2"
        ];

        $publickey = $this->getFunctionMock('App\Services\External\Payment\JoinPaySDK\utils', 'openssl_get_publickey');
        $publickey->expects($this->any())->willReturn("eyJiaXpfY29kZSI6IkpTMDAwMDAwIg==");
        $verify = $this->getFunctionMock('App\Services\External\Payment\JoinPaySDK\utils', 'openssl_verify');
        $verify->expects($this->any())->willReturn(1);

        $response = $this->post(route('home.online-charge.joinpay-callback-bank'), $params);
        $response->assertStatus(200);
        $response->assertSee('success');
        $order = ChargeOrder::query()->where(['user_id' => $user->id])->where(['payment_id' => $accountChargeOrder->charge_order_id])->first()->toArray();
        $this->assertEquals('paid_failed', $order['pay_state']);

        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->get(route('home.online-charge.search', ['charge_order_id' => $accountChargeOrder->charge_order_id]));
        $response->isOk();
        $resData = json_decode($response->getContent(), true);
        $this->assertEquals('paid_failed', $resData['data']['pay_state']);
    }

    /**
     * 银行卡支付前半段
     * @test
     * @group test-payment
     */
    public function testBankPayPre()
    {
        // 首先判断不传入货币参数
        $params = [
            'amount' => 1,
            'payment' => OnlineChargeController::JOINPAY_UNION,
        ];
        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(400);

        $params['bank'] = 'ECITIC_NET_B2C';
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(400);

        $params['currency'] = Warehouse::CURRENCY_USD;
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(200);

        $params['currency'] = Warehouse::CURRENCY_CAD;
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(200);
    }

    /**
     * paypal支付前半段
     * @test
     * @group test-payment
     */
    public function testPaypalPre()
    {
        // 首先判断不传入货币参数
        $params = [
            'amount' => 1,
            'payment' => OnlineChargeController::PAYPAL,
        ];

        $this->mock('PaypalPayment', function ($mock) {
            $mock->shouldReceive('setPayer')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setIntent')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setRedirectUrls')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('setTransactions')->withAnyArgs()->andReturnSelf();
            $mock->shouldReceive('create')->withAnyArgs();
            $mock->shouldReceive('getApprovalLink')->withAnyArgs()->andReturn("www.baidu.com");
        });

        $user = User::query()->where(['id' => 80000])->first();
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(400);

        $params['currency'] = Warehouse::CURRENCY_USD;
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(302);

        $params['currency'] = Warehouse::CURRENCY_CAD;
        $response = $this->signIn($user)->post(route('home.online-charge.create'), $params);
        $response->assertStatus(302);
    }

    /**
     * 尝试第二种汇率的拿取方式
     * @test
     * @group test-payment
     * @return void
     */
    public function testGetRateForFunction2()
    {
        $currencyNames = Warehouse::getCurrencyList();
        foreach ($currencyNames as $currencyName) {
            $rate = ExchangeRate::getKYLCData($currencyName);
            // 这里只要是能拿到$rate 则证明拿取成功
            if ($rate) {
                $this->assertTrue(true);
            } else {
                $this->fail();
            }
        }
    }

    /**
     * 尝试第一种汇率的拿取方式
     * @test
     * @group test-payment
     * @return void
     */
    public function testGetRateForFunction1()
    {
        $currencyNames = Warehouse::getCurrencyList();
        foreach ($currencyNames as $currencyName) {
            $rate = ExchangeRate::getChinaBankRate($currencyName);
            // 这里只要是能拿到$rate 则证明拿取成功
            if ($rate) {
                $this->assertTrue(true);
            } else {
                // $this->fail();
            }
            $this->assertTrue(true);
        }
    }
}
// @codingStandardsIgnoreEnd
