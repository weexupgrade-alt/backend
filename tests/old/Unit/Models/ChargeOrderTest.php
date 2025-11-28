<?php

namespace Tests\old\Unit\Models;

use App\AdminUser;
use App\ChargeOrder;
use App\ChargeInvoice;
use App\User;
use Tests\old\TestCase;

class ChargeOrderTest extends TestCase
{
    protected $chargeOrder;
    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = factory(User::class)->make();
        $this->chargeOrder = new ChargeOrder([
            'user_id' => 1,
            'charge_type' => ChargeOrder::CHARGE_TYPE_OFFLINE,
            'pay_state' => ChargeOrder::STATUS_PENDING,
            'amount' => 100.00,
            'currency' => 'USD',
        ]);
        $this->chargeOrder->setRelation('user', $this->user);
    }

    public function testGetUserActionsForPendingOfflineCharge()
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

    public function testGetUserActionsForRejectedOfflineCharge()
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

    public function testGetUserActionsForCompletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view', 'apply-invoice'], $actions);
    }

    public function testGetUserActionsForOnlineCharge()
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

    public function testGetUserActionsForDeletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        $this->chargeOrder->deleted_at = now();

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsForPendingOfflineCharge()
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

    public function testGetAdminActionsForApprovedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsForCompletedCharge()
    {
        $class = new \ReflectionClass(ChargeOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->chargeOrder->deleted_at = null;

        $actions = $method->invoke($this->chargeOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActionsForOnlineCharge()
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

    public function testGetAdminActionsForDeletedCharge()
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

    public function testIsCompleted()
    {
        $this->chargeOrder->pay_state = ChargeOrder::STATUS_PAID;
        $this->assertTrue($this->chargeOrder->isPaid());
        $this->assertFalse($this->chargeOrder->isPending());
    }

    public function testGetRemittanceAmountAttributeForOfflineCharge()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->amount = 100.00;
        $this->chargeOrder->remittance_currency = 'USD';

        $result = $this->chargeOrder->getRemittanceAmountAttribute();
        $this->assertEquals('100(USD)', $result);
    }

    public function testGetRemittanceAmountAttributeForOnlineChargeWithPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->req_payment_amount = 500.00;
        $this->chargeOrder->payment_amount_currency = 'CNY';
        $this->chargeOrder->amount = 100.00;
        $this->chargeOrder->currency = 'USD';

        $result = $this->chargeOrder->getRemittanceAmountAttribute();
        $this->assertEquals('500(CNY)', $result);
    }

    public function testGetRemittanceAmountAttributeForOnlineChargeWithoutPaymentCurrency()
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

    public function testCanApplyInvoiceTypeForOfflineChargeWithCNY()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->remittance_currency = 'CNY';

        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeForOfflineChargeWithUSD()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_OFFLINE;
        $this->chargeOrder->remittance_currency = 'USD';

        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeForOnlineChargeWithPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->payment_amount_currency = 'CNY';
        $this->chargeOrder->currency = 'USD';

        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCanApplyInvoiceTypeForOnlineChargeWithoutPaymentCurrency()
    {
        $this->chargeOrder->charge_type = ChargeOrder::CHARGE_TYPE_ONLINE;
        $this->chargeOrder->payment_amount_currency = null;
        $this->chargeOrder->currency = 'USD';

        $this->assertFalse($this->chargeOrder->canApplyInvoiceType('vat'));
        $this->assertTrue($this->chargeOrder->canApplyInvoiceType('invoice'));
    }

    public function testCreatorRelationship()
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
