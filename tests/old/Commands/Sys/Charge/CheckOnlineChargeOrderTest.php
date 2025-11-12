<?php

namespace Tests\Commands\Sys\Charge;

use App\ChargeOrder;
use App\Console\Commands\Sys\Charge\CheckOnlineChargeOrder;
use App\Services\Business\Payment\PaymentService;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class CheckOnlineChargeOrderTest extends FeatureTestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->user = User::query()->first();
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayWechatUnPaid
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayWechatUnPaid()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_UNPAID,  //数据库标识支付未支付
            'user_id' => $this->user->id,
            'sub_payment_name' => 'wechat',
            'req_payment_amount' => 300,                    //支付提交的金额
            'created_at' => Carbon::now()->subHours(3),
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "rb_Code" => "100",
                    "r1_MerchantNo" => "888106900005727",
                    "ra_Status" => "100",       //支付成功
                    "r6_BankTrxNo" => "",
                    "rc_CodeMsg" => "",
                    "r0_Version" => "2.5",
                    "r3_Amount" => "0.10",      //支付金额
                    "r4_ProductName" => "Zipto （80000）, 7.2712",
                    "r2_OrderNo" => "240729800000001",
                    "r7_Fee" => "0.00",
                    "hmac" => "64D5CE95BD3BAC4C891FC4DFB276EFCB",
                    "r8_FrpCode" => "WEIXIN_NATIVE",
                    "rf_PayTime" => "",
                    "r5_TrxNo" => ""
                ],
                "status_code" => 200,
                "sign" => "64d5ce95bd3bac4c891fc4dfb276efcb"
            ]
        ];

        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        //超2小时本地状态为未支付，支付平台为支付成功状态
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("未支付状态不正常", $err);

        //API返回支付失败，会自动修改状态到支付失败
        $apiRes['data']['body']['ra_Status'] = '101';
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(0, $artisan->errorsMsg);
        $accountChargeOrder->refresh();
        $this->assertEquals(PaymentService::PAY_STATE_PAID_FAILED, $accountChargeOrder->pay_state);
    }

    /**
     * 超10天的未支付，为修改为支付失败
     * @group CheckOnlineChargeOrderTest-testJoinPayWechatUnPaidToFailed
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayWechatUnPaidToFailed()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_UNPAID,  //数据库标识支付未支付
            'user_id' => $this->user->id,
            'sub_payment_name' => 'wechat',
            'req_payment_amount' => 300,                    //支付提交的金额
            'created_at' => Carbon::now()->subDays(11),
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "rb_Code" => "100",
                    "r1_MerchantNo" => "888106900005727",
                    "ra_Status" => "102",       //支付中
                    "r6_BankTrxNo" => "",
                    "rc_CodeMsg" => "",
                    "r0_Version" => "2.5",
                    "r3_Amount" => "0.10",      //支付金额
                    "r4_ProductName" => "Zipto （80000）, 7.2712",
                    "r2_OrderNo" => "240729800000001",
                    "r7_Fee" => "0.00",
                    "hmac" => "64D5CE95BD3BAC4C891FC4DFB276EFCB",
                    "r8_FrpCode" => "WEIXIN_NATIVE",
                    "rf_PayTime" => "",
                    "r5_TrxNo" => ""
                ],
                "status_code" => 200,
                "sign" => "64d5ce95bd3bac4c891fc4dfb276efcb"
            ]
        ];
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $accountChargeOrder->refresh();
        $this->assertEquals(PaymentService::PAY_STATE_PAID_FAILED, $accountChargeOrder->pay_state);
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayWechatPaid
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayWechatPaid()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_PAID,  //数据库标识支付成功
            'user_id' => $this->user->id,
            'sub_payment_name' => 'wechat',
            'req_payment_amount' => 300,        //支付提交的金额
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "rb_Code" => "100",
                    "r1_MerchantNo" => "888106900005727",
                    "ra_Status" => "101",       //支付失败
                    "r6_BankTrxNo" => "",
                    "rc_CodeMsg" => "",
                    "r0_Version" => "2.5",
                    "r3_Amount" => "0.10",      //支付金额
                    "r4_ProductName" => "Zipto （80000）, 7.2712",
                    "r2_OrderNo" => "240729800000001",
                    "r7_Fee" => "0.00",
                    "hmac" => "64D5CE95BD3BAC4C891FC4DFB276EFCB",
                    "r8_FrpCode" => "WEIXIN_NATIVE",
                    "rf_PayTime" => "",
                    "r5_TrxNo" => ""
                ],
                "status_code" => 200,
                "sign" => "64d5ce95bd3bac4c891fc4dfb276efcb"
            ]
        ];
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        //要检测有状态不对
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("已支付状态不正常", $err);
        //要检测金额不对
        $artisan->checkPaymentAmountResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("支付金额不相等", $err);

        //状态和金额和数据库相等，检测无错误
        $apiRes['data']['body']['ra_Status'] = '100';
        $apiRes['data']['body']['r3_Amount'] = '300';
        $artisan = new CheckOnlineChargeOrder();
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $artisan->checkPaymentAmountResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(0, $artisan->errorsMsg);
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayWechatPaidFailed
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayWechatPaidFailed()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_PAID_FAILED,  //数据库标识支付失败
            'user_id' => $this->user->id,
            'sub_payment_name' => 'wechat',
            'req_payment_amount' => 300,        //支付提交的金额
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "rb_Code" => "100",
                    "r1_MerchantNo" => "888106900005727",
                    "ra_Status" => "100",       //支付成功
                    "r6_BankTrxNo" => "",
                    "rc_CodeMsg" => "",
                    "r0_Version" => "2.5",
                    "r3_Amount" => "0.10",      //支付金额
                    "r4_ProductName" => "Zipto （80000）, 7.2712",
                    "r2_OrderNo" => "240729800000001",
                    "r7_Fee" => "0.00",
                    "hmac" => "64D5CE95BD3BAC4C891FC4DFB276EFCB",
                    "r8_FrpCode" => "WEIXIN_NATIVE",
                    "rf_PayTime" => "",
                    "r5_TrxNo" => ""
                ],
                "status_code" => 200,
                "sign" => "64d5ce95bd3bac4c891fc4dfb276efcb"
            ]
        ];
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("支付失败状态不正常", $err);
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayBankUnpaid
     * @return void
     * @throws \Throwable
     * @group caca
     */
    public function testJoinPayBankUnpaid()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_UNPAID,  //数据库标识支付未支付
            'user_id' => $this->user->id,
            'sub_payment_name' => 'bank',
            'req_payment_amount' => 300,                    //支付提交的金额
            'created_at' => Carbon::now()->subHours(3),
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "biz_code" => "JS000000",
                    "biz_msg" => "成功",
                    "mch_no" => "888106900005727",
                    "rand_str" => "nktpnjucsihqnbtjewzzukdkczzfmxlb",
                ],
                "data" => [
                    "callback_param" => "83225|20|USD",
                    "mch_order_no" => "240727832250006",
                    "jp_order_no" => "100320240727700736631627358208",
                    "order_amount" => '1',
                    "order_status" => "P1000",              //支付成功
                    "pay_success_time" => "2024-07-27 15:59:49",
                ],
            ]
        ];
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        //超2小时本地状态为未支付，支付平台为支付成功状态
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("未支付状态不正常", $err);

        //API返回支付失败，会自动修改状态到支付失败
        $apiRes['data']['data']['order_status'] = 'P4000';
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(0, $artisan->errorsMsg);
        $accountChargeOrder->refresh();
        $this->assertEquals(PaymentService::PAY_STATE_PAID_FAILED, $accountChargeOrder->pay_state);
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayBankPaid
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayBankPaid()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_PAID,  //数据库标识支付成功
            'user_id' => $this->user->id,
            'sub_payment_name' => 'bank',
            'req_payment_amount' => 300,        //支付提交的金额
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "biz_code" => "JS000000",
                    "biz_msg" => "成功",
                    "mch_no" => "888106900005727",
                    "rand_str" => "nktpnjucsihqnbtjewzzukdkczzfmxlb",
                ],
                "data" => [
                    "callback_param" => "83225|20|USD",
                    "mch_order_no" => "240727832250006",
                    "order_amount" => '1',
                    "jp_order_no" => "100320240727700736631627358208",
                    "order_status" => "P2000",              //支付失败
                    "pay_success_time" => "2024-07-27 15:59:49",
                ],
            ]
        ];


        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        //要检测有状态不对
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("已支付状态不正常", $err);

        //状态相等，检测无错误
        $apiRes['data']['data']['order_status'] = 'P1000';
        $artisan = new CheckOnlineChargeOrder();
        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(0, $artisan->errorsMsg);
    }

    /**
     * @group CheckOnlineChargeOrderTest-testJoinPayBankPaidFailed
     * @return void
     * @throws \Throwable
     */
    public function testJoinPayBankPaidFailed()
    {
        $accountChargeOrder = factory(ChargeOrder::class)->create([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_PAID_FAILED,  //数据库标识支付失败
            'user_id' => $this->user->id,
            'sub_payment_name' => 'bank',
            'req_payment_amount' => 300,        //支付提交的金额
        ]);

        $apiRes = [
            'state' => true,
            'code' => 200,
            'data' => [
                "body" => [
                    "biz_code" => "JS000000",
                    "biz_msg" => "成功",
                    "mch_no" => "888106900005727",
                    "rand_str" => "nktpnjucsihqnbtjewzzukdkczzfmxlb",
                ],
                "data" => [
                    "callback_param" => "83225|20|USD",
                    "mch_order_no" => "240727832250006",
                    "order_amount" => '1',
                    "jp_order_no" => "100320240727700736631627358208",
                    "order_status" => "P1000",              //支付成功
                    "pay_success_time" => "2024-07-27 15:59:49",
                ],
            ]
        ];

        $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
        $res = $paymentService->orderQueryStrategy($accountChargeOrder, $apiRes);
        $artisan = new CheckOnlineChargeOrder();
        $artisan->checkPaymentPayStateResponse($paymentService, $accountChargeOrder, $res);
        $this->assertCount(1, $artisan->errorsMsg);
        $err = array_shift($artisan->errorsMsg);
        $this->assertStringContainsString("支付失败状态不正常", $err);
    }
}
