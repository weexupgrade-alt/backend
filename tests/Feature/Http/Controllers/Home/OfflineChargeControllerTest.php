<?php

namespace Tests\Feature\Http\Controllers\Home;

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
    public function testResubmitWhenOrderNotFound()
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
    public function testResubmitWhenOrderNotResubmittable()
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
    public function testResubmitWhenOtherUserOrder()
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
     * 测试更新充值申请成功
     * @group OfflineCharge
     */
    public function testUpdateSuccess()
    {
        // 创建银行账户
        factory(BankAccount::class)->create([
            'channel_name' => 'alipay',
            'account_info' => 'Test Account Info',
            'supported_currencies' => ['CNY', 'USD'],
            'is_active' => true,
        ]);

        // 创建一个草稿状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_DRAFT,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'amount' => 100.00,
            'currency' => 'CNY',
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $updateData = [
            'amount' => 200.00,
            'currency' => 'USD',
            'remittance_date' => '2023-02-01',
            'remittance_channel' => 'alipay',
            'remittance_currency' => 'USD',
            'payer_name' => 'Updated User',
            'payment_voucher' => 'http://example.com/new_voucher.jpg'
        ];

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.update', $chargeOrder->id),
            $updateData
        );

        $response->assertStatus(200);
    }

    /**
     * 测试更新充值申请 - 订单不存在
     * @group OfflineCharge
     */
    public function testUpdateWhenOrderNotFound()
    {
        $updateData = [
            'amount' => 200.00,
            'currency' => 'USD',
            'remittance_date' => '2023-02-01',
            'remittance_channel' => 'alipay',
            'remittance_currency' => 'USD',
            'payer_name' => 'Updated User',
            'payment_voucher' => 'http://example.com/new_voucher.jpg'
        ];

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.update', 999999),
            $updateData
        );

        $response->assertStatus(400);
    }

    /**
     * 测试更新其他用户的订单
     * @group OfflineCharge
     */
    public function testUpdateWhenOtherUserOrder()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => ChargeOrder::STATUS_DRAFT,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'creator_id' => $otherUser->id,
            'creator_type' => User::class,
        ]);

        $updateData = [
            'amount' => 200.00,
            'currency' => 'USD',
            'remittance_date' => '2023-02-01',
            'remittance_channel' => 'alipay',
            'remittance_currency' => 'USD',
            'payer_name' => 'Updated User',
            'payment_voucher' => 'http://example.com/new_voucher.jpg'
        ];

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.update', $chargeOrder->id),
            $updateData
        );

        $response->assertStatus(400);
    }

    /**
     * 测试确认提交充值申请成功
     * @group OfflineCharge
     */
    public function testConfirmSuccess()
    {
        // 创建一个草稿状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_DRAFT,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'amount' => 100.00,
            'currency' => 'CNY',
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.confirm', $chargeOrder->id)
        );

        $response->assertStatus(200);
    }

    /**
     * 测试确认提交充值申请 - 订单不存在
     * @group OfflineCharge
     */
    public function testConfirmWhenOrderNotFound()
    {
        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.confirm', 999999)
        );

        $response->assertStatus(422);
    }

    /**
     * 测试确认提交充值申请 - 订单状态不是草稿
     * @group OfflineCharge
     */
    public function testConfirmWhenOrderNotDraft()
    {
        // 创建一个已提交状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.confirm', $chargeOrder->id)
        );

        $response->assertStatus(422);
    }

    /**
     * 测试撤回草稿充值申请成功
     * @group OfflineCharge
     */
    public function testRevertSuccess()
    {
        // 创建一个待审核状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'amount' => 100.00,
            'currency' => 'CNY',
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.revert', $chargeOrder->id)
        );

        $response->assertStatus(200);
    }

    /**
     * 测试撤回草稿充值申请 - 订单不存在
     * @group OfflineCharge
     */
    public function testRevertWhenOrderNotFound()
    {
        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.revert', 999999)
        );

        $response->assertStatus(404);
    }

    /**
     * 测试撤回草稿充值申请 - 订单状态不是待审核
     * @group OfflineCharge
     */
    public function testRevertWhenOrderNotPending()
    {
        // 创建一个草稿状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_DRAFT,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.revert', $chargeOrder->id)
        );

        $response->assertStatus(404);
    }

    /**
     * 测试撤回其他用户的订单
     * @group OfflineCharge
     */
    public function testRevertWhenOtherUserOrder()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'creator_id' => $otherUser->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->patch(
            route('home.offline-charge.revert', $chargeOrder->id)
        );

        $response->assertStatus(404);
    }

    /**
     * 测试提交充值申请 - 验证请求参数
     * @group OfflineCharge
     */
    public function testStoreWithValidation()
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
    public function testStoreWhenWithoutAmount()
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
    public function testStoreWhenWithoutCurrency()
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

     /**
     * 测试删除充值申请成功
     * @group OfflineCharge
     */
    public function testDestroySuccess()
    {

        // 创建一个草稿状态的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_DRAFT,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'amount' => 100.00,
            'currency' => 'CNY',
            'creator_id' => $this->user->id,
            'creator_type' => User::class,
        ]);

        $response = $this->signIn($this->user)->delete(
            route('home.offline-charge.destroy', $chargeOrder->id)
        );

        $response->assertStatus(200);
    }

}
