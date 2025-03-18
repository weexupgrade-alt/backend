<?php

namespace Tests\Http\Controllers\Api\V2;

use App\Models\WarehouseShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class ShippingOrderControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    public function testShippingChargeCalculate()
    {
        $channelKey = 'FedEx_GRD_LARGE';
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => $channelKey]);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson('api/v2/shipping-charge-calculate', [
            "country_code" => "US",
            "postal_code" => "60632",
            "state" => "IL",
            "weight" => "10",
            "length" => "10",
            "width" => "10",
            "height" => "10"
        ])->assertStatus(200)
        ->assertJsonFragment(['name' => $channelKey]);
    }
}
