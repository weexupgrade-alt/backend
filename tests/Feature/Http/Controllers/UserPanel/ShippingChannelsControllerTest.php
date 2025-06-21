<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\EmailCode;
use App\Services\Internal\Sender\SenderService;
use App\SmsCode;
use App\User;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\FeatureTestCase;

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
        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'UPS_GRD','warehouse_id' => 1,'user_id' => 80000])
        ->assertOk()
        ->assertJsonFragment(['key' => 'UPS_GRD']);

        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'NOT_EXIST','warehouse_id' => 1,'user_id' => 80000])
        ->assertStatus(422);
    }
}
