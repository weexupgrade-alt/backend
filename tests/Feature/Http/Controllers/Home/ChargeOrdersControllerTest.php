<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\ChargeOrder;
use App\ChargeInvoice;
use App\User;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class ChargeOrdersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;


    /**
     * 充值记录-查看列表 - 成功
     * @group ChargeOrders
     */
    public function testIndexSuccess()
    {
        $this->withoutExceptionHandling();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'currency' => 'CNY',
        ]);

        $this->signIn($this->user)->get(
            route('home.charge-orders.index', [
                'charge_type' => 'offline',
                'pay_state' => 'pending',
                'per_page' => 15
            ])
        )->assertStatus(200)->assertSee($chargeOrder->id);
    }

    /**
     * 充值记录-查看列表 - 验证用户隔离
     * @group ChargeOrders
     */
    public function testIndexWithUserIsolation()
    {
        // 创建另一个用户的充值订单
        $otherUser = factory(User::class)->create();
        $otherChargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        // 创建当前用户的充值订单
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.charge-orders.index', ['per_page' => 15])
        );

        $response->assertStatus(200);
        $response->assertSee($chargeOrder->id);
        $response->assertDontSee($otherChargeOrder->id);
    }

    /**
     * 充值记录-查看详情 - 成功
     * @group ChargeOrders
     */
    public function testShowSuccess()
    {
        $this->withoutExceptionHandling();

        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->signIn($this->user)->get(
            route('home.charge-orders.show', ['id' => $chargeOrder->id])
        )->assertStatus(200)->assertSee($chargeOrder->id);
    }

    /**
     * 充值记录-查看其他用户的记录 - 应该失败
     * @group ChargeOrders
     */
    public function testShowWithOtherUserRecord()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
        ]);

        $this->signIn($this->user)->get(
            route('home.charge-orders.show', ['id' => $chargeOrder->id])
        )->assertStatus(404);
    }

    /**
     * 充值记录-查看不存在的记录
     * @group ChargeOrders
     */
    public function testShowWhenNotFound()
    {
        $this->signIn($this->user)->get(
            route('home.charge-orders.show', ['id' => 999999])
        )->assertStatus(404);
    }

    /**
     * 充值记录-申请增值税发票 - 成功
     * @group ChargeOrders
     */
    public function testApplyInvoiceWithVat()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'CNY', // 人民币支持增值税发票
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'tax_number' => '91110000123456789X',
                'email' => 'test@example.com'
            ]
        )->assertStatus(200);

        // 验证数据库中创建了开票申请
        $invoice = ChargeInvoice::where('charge_order_id', $chargeOrder->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals('vat', $invoice->invoice_type);
        $this->assertEquals('Test Company Ltd', $invoice->company_name);
        $this->assertEquals('91110000123456789X', $invoice->tax_number);
        $this->assertEquals('pending', $invoice->invoice_status);
    }

    /**
     * 充值记录-申请普通发票 - 成功
     * @group ChargeOrders
     */
    public function testApplyInvoiceSuccess()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'USD', // 美元支持普通发票
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'invoice',
                'company_name' => 'Test Company Inc',
                'registration_number' => 'REG123456789',
                'company_address' => '123 Test Street, Test City',
                'email' => 'test@example.com'
            ]
        )->assertStatus(200);

        // 验证数据库中创建了开票申请
        $invoice = ChargeInvoice::where('charge_order_id', $chargeOrder->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals('invoice', $invoice->invoice_type);
        $this->assertEquals('Test Company Inc', $invoice->company_name);
        $this->assertEquals('REG123456789', $invoice->registration_number);
        $this->assertEquals('123 Test Street, Test City', $invoice->company_address);
        $this->assertEquals('pending', $invoice->invoice_status);
    }

    /**
     * 充值记录-申请开票 - 验证请求参数
     * @group ChargeOrders
     */
    public function testApplyInvoiceWithValidation()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [] // 缺少必需参数
        )->assertStatus(400);
    }

    /**
     * 充值记录-申请增值税发票不提供税号 - 应该成功（tax_number 现在是可选的）
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenVatWithoutTaxNumber()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'charge_type' => 'offline',
            'remittance_currency' => 'CNY',
        ]);
        // $chargeOrder->remittance_currency = 'CNY';
        // $chargeOrder->save();

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'email' => 'test@example.com'
                // tax_number 是可选的
            ]
        )->assertStatus(200);

        // 验证数据库中创建了开票申请
        $invoice = ChargeInvoice::where('charge_order_id', $chargeOrder->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals('vat', $invoice->invoice_type);
        $this->assertEquals('Test Company Ltd', $invoice->company_name);
        $this->assertNull($invoice->tax_number);
    }

    /**
     * 充值记录-申请普通发票缺少注册号
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenWithoutRegistrationNumber()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'USD',
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'invoice',
                'company_name' => 'Test Company Inc',
                'email' => 'test@example.com'
                // 缺少注册号
            ]
        )->assertStatus(400);
    }

    /**
     * 充值记录-对其他用户的订单申请开票 - 应该失败
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenOtherUserOrder()
    {
        $otherUser = factory(User::class)->create();
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $otherUser->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'CNY',
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'tax_number' => '91110000123456789X',
                'email' => 'test@example.com'
            ]
        )->assertStatus(404);
    }

    /**
     * 充值记录-对未支付订单申请开票 - 应该返回错误
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenUnpaidOrder()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'remittance_currency' => 'CNY',
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'tax_number' => '91110000123456789X',
                'email' => 'test@example.com'
            ]
        )->assertStatus(422);
    }

    /**
     * 充值记录-重复申请开票 - 应该返回错误
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenDuplicate()
    {
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'CNY',
        ]);

        // 创建已存在的开票申请
        factory(ChargeInvoice::class)->create([
            'charge_order_id' => $chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_status' => 'pending',
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'tax_number' => '91110000123456789X',
                'email' => 'test@example.com'
            ]
        )->assertStatus(422);
    }

    /**
     * 充值记录-申请不支持的发票类型 - 应该返回错误
     * @group ChargeOrders
     */
    public function testApplyInvoiceWhenUnsupportedInvoiceType()
    {
        // 创建美元充值订单，但申请增值税发票（不支持）
        $chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'USD',
        ]);

        $this->signIn($this->user)->post(
            route('home.charge-orders.apply-invoice', $chargeOrder->id),
            [
                'invoice_type' => 'vat',
                'company_name' => 'Test Company Ltd',
                'tax_number' => '91110000123456789X',
                'email' => 'test@example.com'
            ]
        )->assertStatus(422);
    }

    /**
     * 充值记录-使用汇款币种过滤 - 成功
     * @group ChargeOrders
     */
    public function testIndexWithRemittanceCurrencyFilter()
    {
        $chargeOrderCNY = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'CNY',
        ]);

        $chargeOrderUSD = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'remittance_currency' => 'USD',
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.charge-orders.index', [
                'remittance_currency' => 'CNY',
                'per_page' => 15
            ])
        );

        $response->assertStatus(200);
        $response->assertSee($chargeOrderCNY->id);
        $response->assertDontSee($chargeOrderUSD->id);
    }

    /**
     * 充值记录-使用创建人过滤 - 成功
     * @group ChargeOrders
     */
    public function testIndexWithCreatorFilter()
    {
        $admin = factory(\App\AdminUser::class)->create([
            'username' => 'testadmin',
        ]);

        $chargeOrderWithCreator = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'creator_id' => $admin->id,
            'creator_type' => \App\AdminUser::class,
        ]);

        $chargeOrderWithoutCreator = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'creator_id' => null,
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.charge-orders.index', [
                'creator' => 'testadmin',
                'per_page' => 15
            ])
        );

        $response->assertStatus(200);
        $response->assertSee($chargeOrderWithCreator->id);
    }

    /**
     * 充值记录-使用汇款日期范围过滤 - 成功
     * @group ChargeOrders
     */
    public function testIndexWithRemittanceDateRangeFilter()
    {
        $chargeOrderInRange = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'remittance_date' => now()->subDays(5),
        ]);

        $chargeOrderOutRange = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'remittance_date' => now()->subDays(15),
        ]);

        $dateRange = now()->subDays(7)->format('Y-m-d') . ' - ' . now()->format('Y-m-d');

        $response = $this->signIn($this->user)->get(
            route('home.charge-orders.index', [
                'remittanceDateRange' => $dateRange,
                'per_page' => 15
            ])
        );

        $response->assertStatus(200);
        $response->assertSee($chargeOrderInRange->id);
    }

    /**
     * 充值记录-使用充值日期范围过滤 - 成功
     * @group ChargeOrders
     */
    public function testIndexWithCreditedDateRangeFilter()
    {
        $chargeOrderInRange = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'paid_at' => now()->subDays(5),
        ]);

        $chargeOrderOutRange = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PAID,
            'paid_at' => now()->subDays(15),
        ]);

        $dateRange = now()->subDays(7)->format('Y-m-d') . ' - ' . now()->format('Y-m-d');

        $response = $this->signIn($this->user)->get(
            route('home.charge-orders.index', [
                'creditedDateRange' => $dateRange,
                'per_page' => 15
            ])
        );

        $response->assertStatus(200);
        $response->assertSee($chargeOrderInRange->id);
    }
}
