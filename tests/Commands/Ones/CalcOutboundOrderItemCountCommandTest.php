<?php

namespace Tests\Commands\Ones;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class CalcOutboundOrderItemCountCommandTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * @test
     * @return void
     */
    public function testHandle(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 3,
        ]);

        // 先把订单 item_count 置为 0
        $order->item_count = 0;
        $order->save();

        $this->artisan("calc:outbound-order-item-count")
            ->assertExitCode(0);
        $this->assertEquals(5, $order->refresh()->item_count);
    }
}
