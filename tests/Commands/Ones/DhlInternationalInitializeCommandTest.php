<?php

namespace Tests\Commands\Ones;

use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class DhlInternationalInitializeCommandTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testInitializeWarehouse()
    {
        $this->artisan("dhl:international-initialize --step=1");
        $this->assertDatabaseHas('warehouse_bind_channels', [
            'warehouse_id' => 1,
            'channel_key' => 'DHL_PACKET_INT_PKY'
        ]);
        $this->assertDatabaseHas('warehouse_bind_channels', [
            'warehouse_id' => 1,
            'channel_key' => 'DHL_PARCEL_INT_STANDARD_PLY'
        ]);
        $this->assertDatabaseHas('warehouse_bind_channels', [
            'warehouse_id' => 1,
            'channel_key' => 'DHL_PARCEL_INT_DIRECT_PLT'
        ]);
    }

    public function testDeleteOldDhlInternationalOrder()
    {
        factory(OutboundOrder::class, 10)->create([
            'user_id' => 80000,
            'state' => 'draft',
            'shipping_channel_key' => $this->faker->randomElement([
                'DHL_GM_PACKET_PLUS', 'DHL_GM_Parcel_Priority', 'DHL_GM_Packet_Priority'
            ]),
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);

        $this->artisan("dhl:international-initialize --step=2");
        $this->assertDatabaseMissing('outbound_orders', [
            'shipping_channel_key' => 'DHL_GM_PACKET_PLUS',
            'deleted_at' => null
        ]);
        $this->assertDatabaseMissing('outbound_orders', [
            'shipping_channel_key' => 'DHL_GM_Parcel_Priority',
            'deleted_at' => null
        ]);
        $this->assertDatabaseMissing('outbound_orders', [
            'shipping_channel_key' => 'DHL_GM_Packet_Priority',
            'deleted_at' => null
        ]);
    }
}
