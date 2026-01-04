<?php

namespace Tests\Unit\Services\Business\Recharge;

use App\BankAccount;
use App\ChargeOrder;
use App\Services\Business\Recharge\OfflineRechargeManager;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\UnitTestCase;

class OfflineRechargeManagerTest extends UnitTestCase
{
    protected $offlineRechargeManager;

    public function setUp(): void
    {
        parent::setUp();
        $this->offlineRechargeManager = new OfflineRechargeManager();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn(['balance' => 9999,'credit' => 9999]);
            $mock->shouldReceive('charge')->withAnyArgs()->andReturn(['statement' => [
                'statement_id' => 'W12345'
            ]]);
        });
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试提交离线充值申请
     */
    public function testSubmitOfflineRechargeApplication()
    {
        // 创建银行账户用于验证
        factory(BankAccount::class)->create([
            'channel_name' => 'BOA_USD',
            'supported_currencies' => ['USD'],
            'is_active' => true,
        ]);

        $ossUrl = 'https://oss.example.com/payment_vouchers/test_voucher.jpg';

        $data = [
            'user_id' => $this->user->id,
            'creator_id' => $this->user->id,
            'creator_type' => 'user',
            'user_visible' => true,
            'amount' => 1000.00,
            'currency' => 'USD',
            'remittance_date' => '2025-08-29',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Test Company',
            'payment_voucher' => $ossUrl,
        ];

        $chargeOrder = $this->offlineRechargeManager->submitOfflineRechargeApplication($data);

        $this->assertInstanceOf(ChargeOrder::class, $chargeOrder);
        $this->assertEquals($this->user->id, $chargeOrder->user_id);
        $this->assertEquals($this->user->id, $chargeOrder->creator_id);
        $this->assertEquals('user', $chargeOrder->creator_type);
        $this->assertTrue($chargeOrder->user_visible);
        $this->assertEquals(1000.00, $chargeOrder->amount);
        $this->assertEquals('USD', $chargeOrder->currency);
        $this->assertEquals('offline', $chargeOrder->charge_type);
        $this->assertEquals('draft', $chargeOrder->pay_state);
        $this->assertEquals('BOA_USD', $chargeOrder->remittance_channel);
        $this->assertEquals('Test Company', $chargeOrder->payer_name);
        $this->assertStringStartsWith('RE', $chargeOrder->charge_order_id);
        $this->assertStringEndsWith($ossUrl, $chargeOrder->payment_voucher);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试提交离线充值申请 - 验证失败
     */
    public function testSubmitOfflineRechargeApplicationWhenValidationFails()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $data = [
            'user_id' => $this->user->id,
            'amount' => -100, // 无效金额
            'currency' => 'USD',
        ];

        $this->offlineRechargeManager->submitOfflineRechargeApplication($data);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试审核通过离线充值
     */
    public function testApproveOfflineRecharge()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $originalBalance = $this->user->balance;
        $reviewerId = 1;
        $bankTransactionNo = 'BANK123456';
        $serviceFeeAmount = 10.00;
        $remittanceAmountCredited = 490.00;

        $result = $this->offlineRechargeManager->approveOfflineRecharge(
            $chargeOrder->id,
            $reviewerId,
            [
                'bank_transaction_no' => $bankTransactionNo,
                'service_fee_amount' => $serviceFeeAmount,
                'remittance_amount_credited' => $remittanceAmountCredited,
            ]
        );

        $this->assertTrue($result);

        $chargeOrder->refresh();
        $this->assertEquals('paid', $chargeOrder->pay_state);
        $this->assertEquals($reviewerId, $chargeOrder->reviewer_id);
        $this->assertEquals($bankTransactionNo, $chargeOrder->bank_transaction_no);
        $this->assertEquals($serviceFeeAmount, $chargeOrder->service_fee_amount);
        $this->assertEquals($remittanceAmountCredited, $chargeOrder->remittance_amount_credited);
        $this->assertTrue($chargeOrder->user_visible);
        $this->assertNotNull($chargeOrder->review_time);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试审核拒绝离线充值
     */
    public function testRejectOfflineRecharge()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $originalBalance = $this->user->balance;
        $reviewerId = 1;
        $rejectReason = [
            'review_comment' => 'Invalid payment voucher',
            'review_image' => 'review_images/invalid_voucher.jpg'
        ];

        $result = $this->offlineRechargeManager->rejectOfflineRecharge(
            $chargeOrder->id,
            $reviewerId,
            $rejectReason
        );

        $this->assertTrue($result);

        $chargeOrder->refresh();
        $this->assertEquals('rejected', $chargeOrder->pay_state);
        $this->assertEquals($reviewerId, $chargeOrder->reviewer_id);
        $this->assertEquals($rejectReason['review_comment'], $chargeOrder->review_comment);
        $this->assertNotNull($chargeOrder->review_time);

        $this->user->refresh();
        $this->assertEquals($originalBalance, $this->user->balance);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试审核通过 - 金额验证失败
     */
    public function testApproveOfflineRechargeWhenAmountMismatch()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $this->expectException(\App\Exceptions\LogicException::class);

        $this->offlineRechargeManager->approveOfflineRecharge(
            $chargeOrder->id,
            1,
            [
                'bank_transaction_no' => 'BANK123456',
                'service_fee_amount' => 10.00,
                'remittance_amount_credited' => 400.00, // 总和不等于500
            ]
        );
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试审核非待审核状态的订单
     */
    public function testApproveOfflineRechargeWhenNonPendingOrder()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $this->expectException(\App\Exceptions\LogicException::class);

        $this->offlineRechargeManager->approveOfflineRecharge(
            $chargeOrder->id,
            1,
            [
                'bank_transaction_no' => 'BANK123456',
                'service_fee_amount' => 0,
                'remittance_amount_credited' => 500.00,
            ]
        );
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取银行账户信息
     */
    public function testGetAvailableBankChannels()
    {
        factory(BankAccount::class)->create([
            'channel_name' => 'BOA_USD',
            'supported_currencies' => ['USD'],
            'is_active' => true,
        ]);

        factory(BankAccount::class)->create([
            'channel_name' => 'ICBC_CNY',
            'supported_currencies' => ['CNY'],
            'is_active' => true,
        ]);

        factory(BankAccount::class)->create([
            'channel_name' => 'INACTIVE_BANK',
            'supported_currencies' => ['USD'],
            'is_active' => false,
        ]);

        $bankChannels = $this->offlineRechargeManager->getAvailableBankChannels();

        $this->assertCount(2, $bankChannels);
        $this->assertContains('BOA_USD', $bankChannels);
        $this->assertContains('ICBC_CNY', $bankChannels);
        $this->assertNotContains('INACTIVE_BANK', $bankChannels);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按渠道获取银行账户信息
     */
    public function testGetBankAccountsByChannel()
    {
        factory(BankAccount::class)->create([
            'channel_name' => 'BOA_USD',
            'supported_currencies' => ['USD'],
            'is_active' => true,
        ]);

        factory(BankAccount::class)->create([
            'channel_name' => 'ICBC_CNY',
            'supported_currencies' => ['CNY'],
            'is_active' => true,
        ]);

        $boaAccount = $this->offlineRechargeManager->getBankAccountsByChannel('BOA_USD');
        $icbcAccount = $this->offlineRechargeManager->getBankAccountsByChannel('ICBC_CNY');
        $nonExistentAccount = $this->offlineRechargeManager->getBankAccountsByChannel('NON_EXISTENT');

        $this->assertNotNull($boaAccount);
        $this->assertEquals('BOA_USD', $boaAccount->channel_name);

        $this->assertNotNull($icbcAccount);
        $this->assertEquals('ICBC_CNY', $icbcAccount->channel_name);

        $this->assertNull($nonExistentAccount);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试更新草稿订单
     */
    public function testUpdateOfflineRechargeOrder()
    {
        factory(BankAccount::class)->create([
            'channel_name' => 'BOA_USD',
            'supported_currencies' => ['USD'],
            'is_active' => true,
        ]);

        factory(BankAccount::class)->create([
            'channel_name' => 'ICBC_CNY',
            'supported_currencies' => ['CNY'],
            'is_active' => true,
        ]);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'creator_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'amount' => 500.00,
            'currency' => 'USD',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Old Name',
        ]);

        // 模拟认证用户
        $this->actingAs($this->user, 'api');

        $updateData = [
            'id' => $chargeOrder->id,
            'amount' => 600.00,
            'currency' => 'USD',
            'remittance_date' => '2025-09-01',
            'remittance_channel' => 'ICBC_CNY',
            'remittance_currency' => 'CNY',
            'payer_name' => 'New Name',
            'payment_voucher' => 'new_voucher.jpg',
        ];

        $updatedOrder = $this->offlineRechargeManager->updateOfflineRechargeOrder($updateData);

        $this->assertEquals(600.00, $updatedOrder->amount);
        $this->assertEquals('ICBC_CNY', $updatedOrder->remittance_channel);
        $this->assertEquals('CNY', $updatedOrder->remittance_currency);
        $this->assertEquals('New Name', $updatedOrder->payer_name);
        $this->assertStringEndsWith('new_voucher.jpg', $updatedOrder->payment_voucher);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试更新草稿订单 - 修改用户ID
     */
    public function testUpdateOfflineRechargeOrderWithUserIdChange()
    {
        factory(BankAccount::class)->create([
            'channel_name' => 'BOA_USD',
            'supported_currencies' => ['USD'],
            'is_active' => true,
        ]);

        $newUser = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'creator_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'amount' => 500.00,
            'currency' => 'USD',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Test',
        ]);

        $oldChargeOrderId = $chargeOrder->charge_order_id;

        // 模拟认证用户
        $this->actingAs($this->user, 'api');

        $updateData = [
            'id' => $chargeOrder->id,
            'user_id' => $newUser->id,
            'amount' => 500.00,
            'currency' => 'USD',
            'remittance_date' => '2025-09-01',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Test',
        ];

        $updatedOrder = $this->offlineRechargeManager->updateOfflineRechargeOrder($updateData);

        $this->assertEquals($newUser->id, $updatedOrder->user_id);
        $this->assertNotEquals($oldChargeOrderId, $updatedOrder->charge_order_id);
        $this->assertStringStartsWith('RE', $updatedOrder->charge_order_id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试更新非草稿状态订单失败
     */
    public function testUpdateOfflineRechargeOrderWhenNonDraftOrderFails()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'creator_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $this->actingAs($this->user, 'api');

        $this->expectException(\App\Exceptions\LogicException::class);

        $updateData = [
            'id' => $chargeOrder->id,
            'amount' => 600.00,
            'currency' => 'USD',
            'remittance_date' => '2025-09-01',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Test',
        ];

        $this->offlineRechargeManager->updateOfflineRechargeOrder($updateData);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试更新他人创建的订单失败
     */
    public function testUpdateOfflineRechargeOrderWhenOtherUserOrderFails()
    {
        $otherUser = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'creator_id' => $otherUser->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        $this->actingAs($this->user, 'api');

        $this->expectException(\App\Exceptions\LogicException::class);

        $updateData = [
            'id' => $chargeOrder->id,
            'amount' => 600.00,
            'currency' => 'USD',
            'remittance_date' => '2025-09-01',
            'remittance_channel' => 'BOA_USD',
            'remittance_currency' => 'USD',
            'payer_name' => 'Test',
        ];

        $this->offlineRechargeManager->updateOfflineRechargeOrder($updateData);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取订单详情 - 使用 creator_id 查询
     */
    public function testGetOfflineRechargeDetailWhenUseCreatorId()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'creator_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
        ]);

        $detail = $this->offlineRechargeManager->getOfflineRechargeDetail(
            $chargeOrder->id,
            $this->user->id
        );

        $this->assertEquals($chargeOrder->id, $detail->id);
        $this->assertEquals($this->user->id, $detail->creator_id);
    }
}
