<?php

namespace Tests\Unit\Services\Business\Recharge;

use App\ChargeOrder;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\User;
use Carbon\Carbon;
use Tests\Unit\UnitTestCase;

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
    public function testGetRechargeRecords()
    {
        // 创建线上充值记录
        factory(ChargeOrder::class, 3)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'online',
            'pay_state' => 'paid',
            'amount' => 500.00,
            'currency' => 'USD',
        ]);

        // 创建线下充值记录
        factory(ChargeOrder::class, 2)->create([
            'user_id' => $this->user->id,
            'charge_type' => 'offline',
            'pay_state' => 'paid',
            'amount' => 1000.00,
            'currency' => 'USD',
        ]);

        // 创建其他用户的记录
        $otherUser = factory(User::class)->create();
        factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'charge_type' => 'online',
            'pay_state' => 'paid',
        ]);

        $records = $this->rechargeRecordManager->getUnifiedRechargeRecords($this->user->id);

        $this->assertEquals(5, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试Admin获取所有用户充值记录
     */
    public function testGetAllRechargeRecordsAsAdmin()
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
    public function testFilterByChargeType()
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
     * 测试按充值状态筛选
     */
    public function testFilterByChargeStatus()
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
    public function testFilterByCurrency()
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
    public function testFilterByDateRange()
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
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => $endDate->format('Y-m-d'),
        ]);

        $this->assertEquals(2, $records->total());
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试按业务编码搜索
     */
    public function testSearchByBusinessCode()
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
    public function testGetRechargeDetail()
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
    public function testGetRechargeDetailAsAdmin()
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
    public function testGetNonExistentRechargeDetail()
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->rechargeRecordManager->getRechargeRecordDetail(99999, $this->user->id);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试获取其他用户的充值记录
     */
    public function testGetOtherUserRechargeDetail()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => 'paid',
        ]);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->rechargeRecordManager->getRechargeRecordDetail($chargeOrder->id, $this->user->id);
    }
}
