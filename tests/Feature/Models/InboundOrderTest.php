<?php

namespace Tests\Feature\Models;

use App\InboundOrder;
use App\CommodityDiscard;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;

class InboundOrderTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetAdminActions()
    {
        $order = factory(InboundOrder::class)->create(
            ['entry_type' => InboundOrder::TYPE_EXPRESS,
            'is_official_shipper' => false]
        );
        $this->assertContains('view', $order->getAdminActions());
        $this->assertContains('export', $order->getAdminActions());
        $this->assertContains('print', $order->getAdminActions());
        $order->state = InboundOrder::STATE_DRAFT;
        $this->assertContains('delete', $order->getAdminActions());
        $this->assertContains('edit-transport', $order->getAdminActions());
        $this->assertNotContains('reserve', $order->getAdminActions());

        $order->state = InboundOrder::STATE_CONFIRMED;
        $this->assertContains('delete', $order->getAdminActions());
        $this->assertContains('edit-transport', $order->getAdminActions());
        $this->assertNotContains('accept', $order->getAdminActions());
        $this->assertNotContains('reject', $order->getAdminActions());
        $order->is_official_shipper = true;
        $this->assertContains('accept', $order->getAdminActions());
        $this->assertContains('reject', $order->getAdminActions());

        $order->state = InboundOrder::STATE_SHIPPING;
        $order->entry_type = InboundOrder::TYPE_FULL;
        $this->assertContains('reserve', $order->getAdminActions());

        $order->state = InboundOrder::STATE_RESERVED;
        $this->assertNotContains('reserve', $order->getAdminActions());
        $this->assertContains('cancel-reserved', $order->getAdminActions());

        $order->delete();
        $this->assertNotContains('delete', $order->getAdminActions());
    }

    public function testGetUserActions()
    {
        $order = factory(InboundOrder::class)->create(
            ['entry_type' => InboundOrder::TYPE_EXPRESS]
        );
        $this->assertContains('view', $order->getUserActions());
        $this->assertContains('export', $order->getUserActions());
        $this->assertContains('print', $order->getUserActions());

        $order->state = InboundOrder::STATE_DRAFT;
        $this->assertContains('delete', $order->getUserActions());
        $this->assertContains('edit', $order->getUserActions());
        $this->assertContains('confirm', $order->getUserActions());

        $order->state = InboundOrder::STATE_CONFIRMED;
        $this->assertNotContains('delete', $order->getUserActions());
        $this->assertContains('edit', $order->getUserActions());
        $this->assertNotContains('confirm', $order->getUserActions());

        $order->state = InboundOrder::STATE_SHIPPING;
        $this->assertNotContains('delete', $order->getUserActions());
        $this->assertContains('edit', $order->getUserActions());
        $this->assertNotContains('confirm', $order->getUserActions());
    }
}
