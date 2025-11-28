<?php

namespace Http\Controllers\Home\OutboundOrderControllerTest;

use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class EditTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => []
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testShow(): void
    {
        $user = User::query()->find(80000);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);

        $response = $this->signIn($user)->get(route('home.outbound-orders.edit', ['outbound_order' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']); // @codingStandardsIgnoreLine

        $response = $this->signIn($user)->get(route('home.outbound-orders.edit', ['outbound_order' => $order->id]));
        $response->assertOk();
    }
}
