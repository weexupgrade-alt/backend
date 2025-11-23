<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\CommodityDiscard;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class CommodityDiscardTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetAdminActions()
    {
        $commodity = factory(Commodity::class)->create(
            ['user_id' => 80000]
        );
        $order = factory(CommodityDiscard::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
                'state' => CommodityDiscard::STATE_DRAFT
            ]
        );
        $this->assertContains('delete', $order->getAdminActions());
        $order->state = CommodityDiscard::STATE_CONFIRM;
        $this->assertContains('finish', $order->getAdminActions());
        $this->assertContains('delete', $order->getAdminActions());
        $order->cancel();
        $this->assertNotContains('delete', $order->getAdminActions());
        $this->assertNotContains('finish', $order->getAdminActions());
    }

    public function testGetUserActions()
    {
        $commodity = factory(Commodity::class)->create(
            ['user_id' => 80000]
        );
        $order = factory(CommodityDiscard::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
                'state' => CommodityDiscard::STATE_DRAFT
            ]
        );
        $this->assertContains('edit', $order->getUserActions());
        $this->assertContains('confirm', $order->getUserActions());
        $this->assertContains('delete', $order->getUserActions());
        $order->state = CommodityDiscard::STATE_CONFIRM;
        $this->assertNotContains('edit', $order->getUserActions());
        $this->assertNotContains('confirm', $order->getUserActions());
        $this->assertNotContains('delete', $order->getUserActions());
        $order->cancel();
        $this->assertNotContains('edit', $order->getUserActions());
        $this->assertNotContains('confirm', $order->getUserActions());
        $this->assertNotContains('delete', $order->getUserActions());
    }
}
