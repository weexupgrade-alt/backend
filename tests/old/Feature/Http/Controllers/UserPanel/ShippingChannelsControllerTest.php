<?php

namespace Tests\Feature\Http\Controllers\UserPanel;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/UserPanel/ShippingChannelsController.php
 */
class ShippingChannelsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 测试用户面板查询渠道JSON
     */
    public function testShippingChannelsController()
    {
        $header = ['Authorization' => 'Bearer ' . config('user_panel_api.api_token')];
        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'UPS_GRD','warehouse_id' => 1,'user_id' => 80000], $header)
        ->assertOk()
        ->assertJsonFragment(['name' => 'UPS_GRD']);

        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'NOT_EXIST','warehouse_id' => 1,'user_id' => 80000], $header)
        ->assertStatus(422);
    }
}
