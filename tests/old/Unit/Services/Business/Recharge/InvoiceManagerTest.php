<?php

namespace Tests\old\Unit\Services\Business\Recharge;

use App\ChargeInvoice;
use App\ChargeOrder;
use App\Services\Business\Recharge\InvoiceManager;
use App\User;
use Illuminate\Support\Facades\Storage;
use Tests\old\Unit\UnitTestCase;

class InvoiceManagerTest extends UnitTestCase
{
    protected $invoiceManager;
    protected $user;
    protected $chargeOrder;

    public function setUp(): void
    {
        parent::setUp();
        $this->invoiceManager = new InvoiceManager();
        $this->user = factory(User::class)->create();
        $this->chargeOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'paid',
            'amount' => 1000.00,
            'currency' => 'USD',
        ]);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试提交发票申请
     */
    public function testSubmitInvoiceApplication()
    {
        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_type' => 'vat',
            'company_name' => 'Test Company Ltd',
            'tax_number' => '123456789012345',
            'company_address' => '123 Test Street, Test City',
            'email' => 'test@example.com',
        ];

        $invoice = $this->invoiceManager->submitInvoiceApplication($data);

        $this->assertInstanceOf(ChargeInvoice::class, $invoice);
        $this->assertEquals($this->chargeOrder->id, $invoice->charge_order_id);
        $this->assertEquals($this->user->id, $invoice->user_id);
        $this->assertEquals('vat', $invoice->invoice_type);
        $this->assertEquals('Test Company Ltd', $invoice->company_name);
        $this->assertEquals('123456789012345', $invoice->tax_number);
        $this->assertEquals('pending', $invoice->invoice_status);
        $this->assertEquals('test@example.com', $invoice->email);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试提交普通发票申请
     */
    public function testSubmitInvoiceApplicationRegular()
    {
        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_type' => 'invoice',
            'company_name' => 'Test Company',
            'registration_number' => 'REG123456',
            'email' => 'invoice@example.com',
        ];

        $invoice = $this->invoiceManager->submitInvoiceApplication($data);

        $this->assertInstanceOf(ChargeInvoice::class, $invoice);
        $this->assertEquals('invoice', $invoice->invoice_type);
        $this->assertEquals('REG123456', $invoice->registration_number);
        $this->assertNull($invoice->tax_number);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试发票申请验证失败 - 缺少必填字段
     */
    public function testSubmitInvoiceApplicationValidationFails()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_type' => 'vat',
            // 缺少 company_name
        ];

        $this->invoiceManager->submitInvoiceApplication($data);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试VAT发票申请 - tax_number 是可选的
     */
    public function testSubmitVatInvoiceWithoutTaxNumber()
    {
        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_type' => 'vat',
            'company_name' => 'Test Company',
            'email' => 'test@example.com',
            // tax_number 是可选的
        ];

        $invoice = $this->invoiceManager->submitInvoiceApplication($data);

        $this->assertInstanceOf(ChargeInvoice::class, $invoice);
        $this->assertEquals('vat', $invoice->invoice_type);
        $this->assertEquals('Test Company', $invoice->company_name);
        $this->assertNull($invoice->tax_number);
        $this->assertEquals('pending', $invoice->invoice_status);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试完成发票处理
     */
    public function testCompleteInvoice()
    {
        Storage::fake('public');

        $invoice = factory(ChargeInvoice::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => $this->chargeOrder->id,
            'invoice_status' => 'pending',
            'email' => 'test@example.com',
        ]);

        $reviewerId = 1;
        $completionData = [
            'invoice_file' => 'invoices/test-invoice.pdf',
            'review_image' => 'reviews/test-review.jpg',
            'review_comment' => 'Invoice completed successfully',
        ];

        $result = $this->invoiceManager->completeInvoice($this->chargeOrder->id, $reviewerId, $completionData);

        $this->assertTrue($result);

        $invoice->refresh();
        $this->assertEquals('issued', $invoice->invoice_status);
        $this->assertEquals($reviewerId, $invoice->reviewer_id);
        $this->assertStringContainsString('invoices/test-invoice.pdf', $invoice->invoice_file);
        $this->assertNotNull($invoice->review_time);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试发票处理失败
     */
    public function testFailInvoice()
    {
        $invoice = factory(ChargeInvoice::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => $this->chargeOrder->id,
            'invoice_status' => 'pending',
        ]);

        $reviewerId = 1;
        $failReason = [
            'review_comment' => 'Invalid company information',
            'review_image' => 'reviews/fail-review.jpg'
        ];

        $result = $this->invoiceManager->failInvoice($this->chargeOrder->id, $reviewerId, $failReason);

        $this->assertTrue($result);

        $invoice->refresh();
        $this->assertEquals('rejected', $invoice->invoice_status);
        $this->assertEquals($reviewerId, $invoice->reviewer_id);
        $this->assertEquals('Invalid company information', $invoice->review_comment);
        $this->assertStringContainsString('reviews/fail-review.jpg', $invoice->review_image);
        $this->assertNotNull($invoice->review_time);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试检查是否可以申请发票
     */
    public function testCanApplyInvoice()
    {
        $result = $this->invoiceManager->canApplyInvoice($this->chargeOrder->id);
        $this->assertTrue($result);

        // 创建一个已有发票的订单
        factory(ChargeInvoice::class)->create([
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_status' => 'pending',
        ]);

        $result = $this->invoiceManager->canApplyInvoice($this->chargeOrder->id);
        $this->assertFalse($result);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试未完成充值订单不能申请发票
     */
    public function testCannotApplyInvoiceForIncompleteOrder()
    {
        $incompleteOrder = factory(ChargeOrder::class)->create([
            'user_id' => $this->user->id,
            'pay_state' => 'pending',
        ]);

        $result = $this->invoiceManager->canApplyInvoice($incompleteOrder->id);
        $this->assertFalse($result);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试无效邮箱验证
     */
    public function testInvalidEmailValidation()
    {
        $this->expectException(\App\Exceptions\LogicException::class);

        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $this->user->id,
            'invoice_type' => 'invoice',
            'company_name' => 'Test Company',
            'email' => 'invalid-email',
        ];

        $this->invoiceManager->submitInvoiceApplication($data);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试用户不匹配验证
     */
    public function testUserMismatchValidation()
    {
        $otherUser = factory(User::class)->create();

        $this->expectException(\App\Exceptions\LogicException::class);

        $data = [
            'charge_order_id' => $this->chargeOrder->id,
            'user_id' => $otherUser->id, // 不匹配的用户ID
            'invoice_type' => 'invoice',
            'company_name' => 'Test Company',
        ];

        $this->invoiceManager->submitInvoiceApplication($data);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试完成发票处理 - 非待处理状态
     */
    public function testCompleteInvoiceNonPendingStatus()
    {
        $invoice = factory(ChargeInvoice::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => $this->chargeOrder->id,
            'invoice_status' => 'issued', // 已经完成的状态
        ]);

        $this->expectException(\App\Exceptions\LogicException::class);

        $completionData = [
            'invoice_file' => 'invoices/test-invoice.pdf',
        ];

        $this->invoiceManager->completeInvoice($this->chargeOrder->id, 1, $completionData);
    }

    /**
     * @group Unit/Services/Business/Recharge
     * 测试发票处理失败 - 非待处理状态
     */
    public function testFailInvoiceNonPendingStatus()
    {
        $invoice = factory(ChargeInvoice::class)->create([
            'user_id' => $this->user->id,
            'charge_order_id' => $this->chargeOrder->id,
            'invoice_status' => 'issued', // 已经完成的状态
        ]);

        $this->expectException(\App\Exceptions\LogicException::class);

        $failReason = [
            'fail_reason' => 'Invalid company information',
            'review_image' => 'reviews/fail-review.jpg'
        ];

        $this->invoiceManager->failInvoice($this->chargeOrder->id, 1, $failReason);
    }
}
