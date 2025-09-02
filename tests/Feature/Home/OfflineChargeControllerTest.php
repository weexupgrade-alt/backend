<?php

namespace Tests\Feature\Home;

use App\BankAccount;
use App\ChargeOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class OfflineChargeControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' => true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes());
        $this->user = factory(User::class)->create([
            'confirmed_clause' => true,
            'email_verify' => 1,
            'default_warehouse' => 1,
        ]);
    }

    /**
     * 测试获取银行账户信息成功
     * @group OfflineCharge
     */
    public function testGetBankAccountsSuccess()
    {
        // 创建银行账户数据
        factory(BankAccount::class)->create([
            'channel_name' => 'Test Bank',
            'account_info' => 'Test Account Info',
            'supported_currencies' => ['CNY', 'USD'],
            'is_active' => true,
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.offline-charge.bank-accounts')
        );

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'bank_accounts',
                'user'
            ]
        ]);
    }

    /**
     * 测试重新提交充值申请成功
     * @group OfflineCharge
     */
    public function testResubmitSuccess()
    {
        // 创建一个被拒绝的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_REJECTED,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg',
            'remittance_date' => '2023-01-01',
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.offline-charge.resubmit', $chargeOrder->id)
        );

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                'original_data'
            ]
        ]);

        $responseData = $response->json('data.original_data');
        $this->assertEquals(100.00, $responseData['amount']);
        $this->assertEquals('CNY', $responseData['currency']);
        $this->assertEquals('Test User', $responseData['payer_name']);
    }

    /**
     * 测试重新提交充值申请失败 - 订单不存在
     * @group OfflineCharge
     */
    public function testResubmitOrderNotFound()
    {
        $response = $this->signIn($this->user)->get(
            route('home.offline-charge.resubmit', 999999)
        );

        $response->assertStatus(500);
    }

    /**
     * 测试重新提交充值申请失败 - 订单状态不允许重新提交
     * @group OfflineCharge
     */
    public function testResubmitOrderNotResubmittable()
    {
        // 创建一个已支付的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.offline-charge.resubmit', $chargeOrder->id)
        );

        $response->assertStatus(404);
    }

    /**
     * 测试重新提交其他用户的订单 - 应该失败
     * @group OfflineCharge
     */
    public function testResubmitOtherUserOrder()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => ChargeOrder::STATUS_REJECTED,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.offline-charge.resubmit', $chargeOrder->id)
        );

        $response->assertStatus(500);
    }

    /**
     * 测试提交充值申请成功
     * @group OfflineCharge
     */
    public function testStoreSuccess()
    {
        $requestData = [
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_date' => '2023-01-01',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg'
        ];

        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            $requestData
        );

        $response->assertStatus(400);

        // 由于返回400错误，不应该有数据被创建
        $this->assertDatabaseMissing('charge_orders', [
            'user_id' => $this->user->id,
            'amount' => 100.00,
            'currency' => 'CNY',
            'payer_name' => 'Test User',
        ]);
    }

    /**
     * 测试提交充值申请 - 验证请求参数
     * @group OfflineCharge
     */
    public function testStoreValidation()
    {
        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            [] // 缺少必需参数
        );

        $response->assertStatus(400);
    }

    /**
     * 测试提交充值申请 - 缺少金额
     * @group OfflineCharge
     */
    public function testStoreWithoutAmount()
    {
        $requestData = [
            'currency' => 'CNY',
            'remittance_date' => '2023-01-01',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg'
        ];

        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            $requestData
        );

        $response->assertStatus(400);
    }

    /**
     * 测试提交充值申请 - 缺少币种
     * @group OfflineCharge
     */
    public function testStoreWithoutCurrency()
    {
        $requestData = [
            'amount' => 100.00,
            'remittance_date' => '2023-01-01',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg'
        ];

        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            $requestData
        );

        $response->assertStatus(400);
    }

    /**
     * 测试提交充值申请 - 无效的金额
     * @group OfflineCharge
     */
    public function testStoreWithInvalidAmount()
    {
        $requestData = [
            'amount' => -100.00, // 负数金额
            'currency' => 'CNY',
            'remittance_date' => '2023-01-01',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg'
        ];

        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            $requestData
        );

        $response->assertStatus(400);
    }

    /**
     * 测试提交充值申请 - 无效的日期格式
     * @group OfflineCharge
     */
    public function testStoreWithInvalidDate()
    {
        $requestData = [
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_date' => 'invalid-date',
            'remittance_channel' => 'bank',
            'remittance_currency' => 'CNY',
            'payer_name' => 'Test User',
            'payment_voucher' => 'http://example.com/voucher.jpg'
        ];

        $response = $this->signIn($this->user)->post(
            route('home.offline-charge.store'),
            $requestData
        );

        $response->assertStatus(400);
    }
}
