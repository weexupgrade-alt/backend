<?php

namespace Tests\old\Unit\Services\Business\Recharge;

use App\AdminUser;
use App\ChargeOrder;
use App\ChargeInvoice;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\old\Unit\UnitTestCase;

class RechargeRecordManagerTest extends UnitTestCase
{
    protected $rechargeRecordManager;
    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->rechargeRecordManager = new RechargeRecordManager();
        $this->user = factory(User::class)->create();
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取用户充值记录列表
     */
    public function testGetUnifiedRechargeRecords()
    {
        // 创建线上充值记录
        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'online',
            'pay_state' => 'paid',
            'amount' => 500.00,
            'currency' => 'USD',
            'user_visible' => true,
        ]);

        // 创建线下充值记录
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
            'amount' => 1000.00,
            'currency' => 'USD',
            'user_visible' => true,
        ]);

        // 创建不可见的充值记录
        factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
            'user_visible' => false,
        ]);

        // 创建其他用户的记录
        $otherUser = factory(User::class)->create();
        factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'charge_type' => 'online',
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id);

        // 只返回 user_visible = true 的记录
        $this->assertEquals(5, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试Admin获取所有用户充值记录
     */
    public function testGetUnifiedRechargeRecordsWhenAdminUser()
    {
        $user1 = factory(User::class)->create();
        $user2 = factory(User::class)->create();

        factory(ChargeOrder::class, 2)->create([
            'user_id' => $user1->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $user2->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords();

        $this->assertEquals(5, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按充值类型筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByChargeType()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'online',
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
        ]);

        $onlineRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'charge_type' => 'online'
        ]);

        $offlineRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'charge_type' => 'offline'
        ]);

        $this->assertEquals(2, $onlineRecords->total());
        $this->assertEquals(3, $offlineRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按收款渠道筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByRemittanceChannel()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'paid',
        ]);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'paid'
        ]);

        factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_status' => 'issued',
        ]);
        $uninvoicedRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'invoice_status' => 'uninvoiced'
        ]);

        $issuedRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'invoice_status' => 'issued'
        ]);

        $this->assertEquals(2, $uninvoicedRecords->total());
        $this->assertEquals(1, $issuedRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按收款渠道筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByInvoiceStatus()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'remittance_channel' => 'pufa_bank'
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'remittance_channel' => 'payoneer'
        ]);

        $pufaRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittance_channel' => 'pufa_bank'
        ]);

        $payoneerRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittance_channel' => 'payoneer'
        ]);

        $this->assertEquals(2, $pufaRecords->total());
        $this->assertEquals(3, $payoneerRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按充值状态筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByChargeStatus()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
        ]);

        $pendingRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'pay_state' => 'pending'
        ]);

        $approvedRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'pay_state' => 'paid'
        ]);

        $this->assertEquals(2, $pendingRecords->total());
        $this->assertEquals(3, $approvedRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按币种筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByCurrency()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'currency' => 'USD',
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'currency' => 'CNY',
            'pay_state' => 'paid',
        ]);

        $usdRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'currency' => 'USD'
        ]);

        $cnyRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'currency' => 'CNY'
        ]);

        $this->assertEquals(2, $usdRecords->total());
        $this->assertEquals(3, $cnyRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按日期范围筛选
     */
    public function testGetUnifiedRechargeRecordsWhenFilterByDateRange()
    {
        $startDate = Carbon::now()->subDays(10);
        $endDate = Carbon::now()->subDays(5);

        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'created_at' => $startDate->addDays(2),
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'created_at' => Carbon::now()->subDays(2),
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'queryDateRange' => $startDate->format('Y-m-d') . ' - ' . $endDate->format('Y-m-d'),
        ]);

        $this->assertEquals(2, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按业务编码搜索
     */
    public function testGetUnifiedRechargeRecordsWhenSearchByBusinessCode()
    {
        factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => 'ORC1234567890123456',
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => 'ORC9876543210987654',
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'charge_order_id' => 'ORC1234567890123456'
        ]);

        $this->assertEquals(1, $records->total());
        $this->assertEquals('ORC1234567890123456', $records->first()->charge_order_id);
    }


    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取充值记录详情
     */
    public function testGetRechargeRecordDetail()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'paid',
            'amount' => 1000.00,
            'currency' => 'USD',
        ]);

        $detail = $this->rechargeRecordManager->getRechargeRecordDetail($chargeOrder->id, $this->user->id);

        $this->assertInstanceOf(ChargeOrder::class, $detail);
        $this->assertEquals($chargeOrder->id, $detail->id);
        $this->assertEquals($this->user->id, $detail->user_id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试Admin获取任意用户充值详情
     */
    public function testGetRechargeRecordDetailWhenAdminUser()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'paid',
        ]);

        $detail = $this->rechargeRecordManager->getRechargeRecordDetail($chargeOrder->id, null);

        $this->assertInstanceOf(ChargeOrder::class, $detail);
        $this->assertEquals($chargeOrder->id, $detail->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取不存在的充值记录
     */
    public function testGetRechargeRecordDetailWhenNotExists()
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->rechargeRecordManager->getRechargeRecordDetail(99999, $this->user->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取其他用户的充值记录
     */
    public function testGetRechargeRecordDetailWhenOtherUser()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => 'paid',
        ]);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->rechargeRecordManager->getRechargeRecordDetail($chargeOrder->id, $this->user->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按汇款币种筛选
     */
    public function testGetRechargeRecordDetailWhenFilterByRemittanceCurrency()
    {
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'remittance_currency' => 'USD',
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'remittance_currency' => 'CNY',
            'pay_state' => 'paid',
        ]);

        $usdRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittance_currency' => 'USD'
        ]);

        $cnyRecords = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittance_currency' => 'CNY'
        ]);

        $this->assertEquals(2, $usdRecords->total());
        $this->assertEquals(3, $cnyRecords->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按创建者筛选
     */
    public function testGetRechargeRecordDetailWhenFilterByCreator()
    {
        $admin1 = factory(AdminUser::class)->create(['username' => 'admin_zhang']);
        $admin2 = factory(AdminUser::class)->create(['username' => 'admin_wang']);

        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'creator_id' => $admin1->id,
            'creator_type' => 'App\AdminUser',
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'creator_id' => $admin2->id,
            'creator_type' => 'App\AdminUser',
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'creator' => 'zhang'
        ]);

        $this->assertEquals(2, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按汇款日期范围筛选
     */
    public function testGetRechargeRecordDetailWhenFilterByRemittanceDateRange()
    {
        $startDate = Carbon::now()->subDays(10);
        $endDate = Carbon::now()->subDays(5);

        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'remittance_date' => $startDate->copy()->addDays(2),
            'pay_state' => 'paid',
        ]);

        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'remittance_date' => Carbon::now()->subDays(2),
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittanceDateRange' => $startDate->format('Y-m-d') . ' - ' . $endDate->format('Y-m-d'),
        ]);

        $this->assertEquals(2, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试汇款日期范围筛选时导出时间限制
     */
    public function testGetRechargeRecordDetailWhenRemittanceDateRangeExportTimeLimit()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $startDate = Carbon::now()->subMonths(4);
        $endDate = Carbon::now();

        $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id, [
            'remittanceDateRange' => $startDate->format('Y-m-d') . ' - ' . $endDate->format('Y-m-d'),
        ], 15, true);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试确认线下充值
     */
    public function testConfirmOfflineRecharge()
    {
        $admin = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'creator_id' => $admin->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $result = $this->rechargeRecordManager->confirmOfflineRecharge($chargeOrder->id);

        $this->assertTrue($result);
        $this->assertEquals('pending', $chargeOrder->fresh()->pay_state);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试确认线下充值 - 订单状态错误
     */
    public function testConfirmOfflineRechargeWithWrongState()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $admin = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'creator_id' => $admin->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $this->rechargeRecordManager->confirmOfflineRecharge($chargeOrder->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试确认线下充值 - 创建者不匹配
     */
    public function testConfirmOfflineRechargeWithWrongCreator()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $admin1 = factory(AdminUser::class)->create();
        $admin2 = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin2->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'creator_id' => $admin1->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $this->rechargeRecordManager->confirmOfflineRecharge($chargeOrder->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试撤销线下充值
     */
    public function testRevertOfflineRecharge()
    {
        $admin = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'creator_id' => $admin->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $result = $this->rechargeRecordManager->revertOfflineRecharge($chargeOrder->id);

        $this->assertTrue($result);
        $this->assertEquals('draft', $chargeOrder->fresh()->pay_state);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试撤销线下充值 - 订单状态错误
     */
    public function testRevertOfflineRechargeWithWrongState()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $admin = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'draft',
            'creator_id' => $admin->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $this->rechargeRecordManager->revertOfflineRecharge($chargeOrder->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试撤销线下充值 - 创建者不匹配
     */
    public function testRevertOfflineRechargeWithWrongCreator()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $admin1 = factory(AdminUser::class)->create();
        $admin2 = factory(AdminUser::class)->create();
        Auth::shouldReceive('id')->andReturn($admin2->id);

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'pending',
            'creator_id' => $admin1->id,
            'creator_type' => 'App\AdminUser',
        ]);

        $this->rechargeRecordManager->revertOfflineRecharge($chargeOrder->id);
    }
}
