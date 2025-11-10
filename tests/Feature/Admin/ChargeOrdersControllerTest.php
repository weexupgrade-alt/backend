<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\ChargeOrder;
use App\ChargeInvoice;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class ChargeOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = factory(User::class)->make(['balance' => 100, 'credit' => 100, 'confirmed_clause' => true, 'email_verify' => 1]);
        $this->mockUserPanel($user->getAttributes(), [
            'charge' => [
                'return' => [
                    'statement' =>
                        [
                            'statement_id' => 'W1234567890',
                        ]
                ]
            ]
        ]);
    }

    /**
     * 充值订单-查看列表 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersIndexSuccess()
    {
        $this->withoutExceptionHandling();
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'currency' => 'CNY',
        ]);

        $this->adminSignIn($adminUser)->get(
            route('admin.charge-orders.index', [
                'charge_type' => 'offline',
                'pay_state' => 'pending',
                'per_page' => 15
            ])
        )->assertStatus(200)->assertSee($chargeOrder->id);
    }

    /**
     * 充值订单-查看列表（带新增过滤器）- 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersIndexWithNewFiltersSuccess()
    {
        $this->withoutExceptionHandling();
        $adminUser = factory(AdminUser::class)->create();
        $creator = factory(AdminUser::class)->create(['username' => 'creator_admin']);
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'creator_id' => $creator->id,
            'creator_type' => \App\AdminUser::class,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_currency' => 'USD',
        ]);

        $this->adminSignIn($adminUser)->get(
            route('admin.charge-orders.index', [
                'charge_type' => 'offline',
                'pay_state' => 'pending',
                'remittance_currency' => 'USD',
                'creator' => 'creator_admin',
                'per_page' => 15
            ])
        )->assertStatus(200)->assertSee($chargeOrder->id);
    }

    /**
     * 充值订单-按充值日期筛选- 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersIndexWithCreditedDateRangeFiltersSuccess()
    {
        $this->withoutExceptionHandling();
        $adminUser = factory(AdminUser::class)->create();
        $creator = factory(AdminUser::class)->create(['username' => 'creator_admin']);
        $user = factory(User::class)->create();
        $chargeOrderInRange = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'creator_id' => $creator->id,
            'creator_type' => \App\AdminUser::class,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'paid_at' => now()->subDays(5),
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_currency' => 'USD',
        ]);

        $chargeOrderOutRange = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'creator_id' => $creator->id,
            'creator_type' => \App\AdminUser::class,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'paid_at' => now()->subDays(15),
            'amount' => 100.00,
            'currency' => 'CNY',
            'remittance_currency' => 'USD',
        ]);

        $dateRange = now()->subDays(7)->format('Y-m-d') . ' - ' . now()->format('Y-m-d');

        $this->adminSignIn($adminUser)->get(
            route('admin.charge-orders.index', [
                'creditedDateRange' => $dateRange,
                'per_page' => 15
            ])
        )->assertStatus(200)->assertSee($chargeOrderInRange->id)->assertDontSee($chargeOrderOutRange->id);
    }


    /**
     * 充值订单-查看详情 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersShowSuccess()
    {
        $this->withoutExceptionHandling();
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->adminSignIn($adminUser)->get(
            route('admin.charge-orders.show', ['id' => $chargeOrder->id])
        )->assertStatus(200)->assertSee($chargeOrder->id);
    }

    /**
     * 充值订单-审核通过 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersApproveSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'actual_deposit_amount' => 100.00,
            'currency' => 'USD',
            'remittance_currency' => 'USD',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.approve', $chargeOrder->id),
            [
                'bank_transaction_no' => 'TXN123456789',
                'service_fee_amount' => 0,
                'remittance_amount_credited' => 100.00,
            ]
        )->assertStatus(200);

        // 验证数据库状态更新
        $chargeOrder->refresh();
        $this->assertEquals(ChargeOrder::STATUS_PAID, $chargeOrder->pay_state);
        $this->assertEquals('TXN123456789', $chargeOrder->bank_transaction_no);
        $this->assertEquals($adminUser->id, $chargeOrder->reviewer_id);
    }

    /**
     * 充值订单-审核通过（带新增字段）- 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersApproveWithNewFieldsSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'actual_deposit_amount' => 100.00,
            'currency' => 'USD',
            'remittance_currency' => 'USD',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.approve', $chargeOrder->id),
            [
                'bank_transaction_no' => 'TXN123456789',
                'service_fee_amount' => 5.00,
                'remittance_amount_credited' => 95.00,
            ]
        )->assertStatus(200);

        // 验证数据库状态更新
        $chargeOrder->refresh();
        $this->assertEquals(ChargeOrder::STATUS_PAID, $chargeOrder->pay_state);
        $this->assertEquals('TXN123456789', $chargeOrder->bank_transaction_no);
        $this->assertEquals($adminUser->id, $chargeOrder->reviewer_id);
    }

    /**
     * 充值订单-审核通过 - 验证请求参数
     * @group ChargeOrders
     */
    public function testChargeOrdersApproveValidation()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.approve', $chargeOrder->id),
            [] // 缺少必需参数
        )->assertStatus(400); // Laravel 验证失败在 Feature 测试中返回400
    }

    /**
     * 充值订单-拒绝申请 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersRejectSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.reject', $chargeOrder->id),
            [
                'review_comment' => 'Invalid documents, please resubmit',
                'review_image' => 'path/to/review_image.jpg'
            ]
        )->assertStatus(200);

        // 验证数据库状态更新
        $chargeOrder->refresh();
        $this->assertEquals(ChargeOrder::STATUS_REJECTED, $chargeOrder->pay_state);
        $this->assertEquals('Invalid documents, please resubmit', $chargeOrder->review_comment);
        $this->assertEquals($adminUser->id, $chargeOrder->reviewer_id);
    }

    /**
     * 充值订单-拒绝申请 - 验证请求参数
     * @group ChargeOrders
     */
    public function testChargeOrdersRejectValidation()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.reject', $chargeOrder->id),
            [] // 缺少必需参数
        )->assertStatus(400); // Laravel 验证失败在 Feature 测试中返回400
    }

    /**
     * 充值订单-完成开票 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersInvoiceApproveSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
        ]);

        $invoice = factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $user->id,
            'invoice_status' => 'pending',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.invoice-approve', $chargeOrder->id),
            ['invoice_file' => 'path/to/invoice.pdf']
        )->assertStatus(200);

        // 验证数据库状态更新
        $chargeOrder->refresh();
        $this->assertEquals(ChargeOrder::STATUS_ISSUED, $chargeOrder->pay_state);

        $invoice->refresh();
        $this->assertEquals(ChargeInvoice::STATUS_ISSUED, $invoice->invoice_status);
        $this->assertStringEndsWith('path/to/invoice.pdf', $invoice->invoice_file);
    }

    /**
     * 充值订单-完成开票 - 验证请求参数
     * @group ChargeOrders
     */
    public function testChargeOrdersInvoiceApproveValidation()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
        ]);

        $invoice = factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $user->id,
            'invoice_status' => 'pending',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.invoice-approve', $invoice->id),
            [] // 缺少必需参数
        )->assertStatus(400); // Laravel 验证失败在 Feature 测试中返回400
    }

    /**
     * 充值订单-拒绝开票 - 成功
     * @group ChargeOrders
     */
    public function testChargeOrdersInvoiceRejectSuccess()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
        ]);

        $invoice = factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $user->id,
            'invoice_status' => 'pending',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.invoice-reject', $chargeOrder->id),
            [
                'review_comment' => 'Incomplete company information, please provide complete details',
                'review_image' => 'path/to/review_image.jpg'
            ]
        )->assertStatus(200);

        // 验证数据库状态更新
        $invoice->refresh();
        $this->assertEquals('rejected', $invoice->invoice_status);
        $this->assertEquals('Incomplete company information, please provide complete details', $invoice->review_comment);
    }

    /**
     * 充值订单-拒绝开票 - 验证请求参数
     * @group ChargeOrders
     */
    public function testChargeOrdersInvoiceRejectValidation()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
        ]);

        $invoice = factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $user->id,
            'invoice_status' => 'pending',
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.invoice-reject', $invoice->id),
            [] // 缺少必需参数
        )->assertStatus(400); // Laravel 验证失败在 Feature 测试中返回400
    }

    /**
     * 充值订单-审核已处理的订单 - 应该返回错误
     * @group ChargeOrders
     */
    public function testChargeOrdersApproveAlreadyProcessedOrder()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID, // 已支付状态
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.approve', $chargeOrder->id),
            [
                'bank_transaction_no' => 'TXN123456789',
                'service_fee_amount' => 0,
                'remittance_amount_credited' => 100.00,
            ]
        )->assertStatus(400);
    }

    /**
     * 充值订单-拒绝已处理的订单 - 应该返回错误
     * @group ChargeOrders
     */
    public function testChargeOrdersRejectAlreadyProcessedOrder()
    {
        $adminUser = factory(AdminUser::class)->create();
        $user = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID, // 已支付状态
        ]);

        $this->adminSignIn($adminUser)->patch(
            route('admin.charge-orders.reject', $chargeOrder->id),
            ['review_comment' => 'Test rejection reason']
        )->assertStatus(400);
    }
}
