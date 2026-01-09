<?php

namespace Tests\Unit\Models;

use App\AdminUser;
use App\ChargeOrder;
use App\ChargeInvoice;
use App\User;
use Tests\UnitTestCase;

class ChargeOrderTest extends UnitTestCase
{
    protected $chargeOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chargeOrder = new ChargeOrder([
            'user_id' => 1,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'currency' => 'USD',
        ]);
        $this->chargeOrder->setRelation('user', $this->user);
    }

    public function testGetUserActionsWhenPendingOfflineCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PENDING;
        $this->chargeOrder->creator_id = 999; // 设置为非当前用户ID
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetUserActionsWhenRejectedOfflineCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_REJECTED;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'resubmit'], $actions);
    }

    public function testGetUserActionsWhenCompletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'apply-invoice'], $actions);
    }

    public function testGetUserActionsWhenOnlineCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'apply-invoice'], $actions);
    }

    public function testGetUserActionsWhenDeletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->deleted_at = now();

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsWhenPendingOfflineCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PENDING;
        $this->chargeOrder->creator_id = 999; // 设置为非当前用户ID
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'approve', 'reject'], $actions);
    }

    public function testGetAdminActionsWhenApprovedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsWhenCompletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsWhenOnlineCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsWithProcessingInvoice()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        // 创建一个有 status 属性的 invoice 对象
        $invoice = new ChargeInvoice();
        $invoice->invoice_status = 'pending';
        $this->chargeOrder->setRelation('invoice', $invoice);
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'invoice-approve','invoice-reject'], $actions);
    }

    public function testGetAdminActionsWhenDeletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->deleted_at = now();

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testIsOnline()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->assertTrue($this->chargeOrder->isOnline());
        $this->assertFalse($this->chargeOrder->isOffline());
    }

    public function testIsOffline()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->assertTrue($this->chargeOrder->isOffline());
        $this->assertFalse($this->chargeOrder->isOnline());
    }

    public function testIsPending()
    {
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PENDING;
        $this->assertTrue($this->chargeOrder->isPending());
        $this->assertFalse($this->chargeOrder->isPaid());
    }


    public function testIsRejected()
    {
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_REJECTED;
        $this->assertTrue($this->chargeOrder->isRejected());
        $this->assertFalse($this->chargeOrder->isPending());
    }

    public function testIsPaid()
    {
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->assertTrue($this->chargeOrder->isPaid());
        $this->assertFalse($this->chargeOrder->isPending());
    }

    public function testGetRemittanceAmountAttributeWhenOfflineCharge()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->amount = 100.00;
        $this->chargeOrder->remittance_currency = 'USD';

        $result = $this->chargeOrder->getRemittanceAmountAttribute();
        $this->assertEquals('100(USD)', $result);
    }

    public function testGetRemittanceAmountAttributeWhenOnlineChargeWithPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->req_payment_amount = 500.00;
        $this->chargeOrder->payment_amount_currency = 'CNY';
        $this->chargeOrder->amount = 100.00;
        $this->chargeOrder->currency = 'USD';

        $result = $this->chargeOrder->getRemittanceAmountAttribute();
        $this->assertEquals('500(CNY)', $result);
    }

    public function testGetRemittanceAmountAttributeWhenOnlineChargeWithoutPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->payment_amount_currency = null;
        $this->chargeOrder->amount = 100.00;
        $this->chargeOrder->currency = 'USD';

        $result = $this->chargeOrder->getRemittanceAmountAttribute();
        $this->assertEquals('100(USD)', $result);
    }

    public function testGetDepositAmountAttribute()
    {
        $this->chargeOrder->actual_deposit_amount = 95.00;
        $this->chargeOrder->currency = 'USD';

        $result = $this->chargeOrder->getDepositAmountAttribute();
        $this->assertEquals('95(USD)', $result);
    }

    public function testGetServiceFeeAttribute()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->service_fee_amount = 95.00;
        $this->chargeOrder->currency = 'USD';

        $result = $this->chargeOrder->getServiceFeeAttribute();
        $this->assertEquals('95(USD)', $result);

        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->remittance_currency = 'CNY';
        $result = $this->chargeOrder->getServiceFeeAttribute();
        $this->assertEquals('95(CNY)', $result);
    }

    public function testCanApplyInvoiceTypeWhenOfflineChargeWithCNY()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->remittance_currency = 'CNY';

        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeWhenOfflineChargeWithUSD()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->remittance_currency = 'USD';

        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeWhenOnlineChargeWithPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->payment_amount_currency = 'CNY';
        $this->chargeOrder->currency = 'USD';

        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeWhenOnlineChargeWithoutPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->payment_amount_currency = null;
        $this->chargeOrder->currency = 'USD';

        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCreator()
    {
        $adminUser = new AdminUser();
        $adminUser->id = 1;

        $this->chargeOrder->creator_id = 1;
        $this->chargeOrder->creator_type = AdminUser::class;
        $this->chargeOrder->setRelation('creator', $adminUser);

        $this->assertInstanceOf(AdminUser::class, $this->chargeOrder->creator);
        $this->assertEquals(1, $this->chargeOrder->creator->id);
    }
}
