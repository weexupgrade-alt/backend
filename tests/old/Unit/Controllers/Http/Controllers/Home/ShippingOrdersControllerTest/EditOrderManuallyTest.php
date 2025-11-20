<?php

namespace Http\Controllers\Home\ShippingOrdersControllerTest;

use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class EditOrderManuallyTest extends TestCase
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
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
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
    public function testEditOrderManually()
    {
        $user = User::query()->find(80000);
        $outbound = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outbound->id,
        ]);
        $response = $this->signIn($user)->get(
            route('home.shipping-orders.edit-order-manually', [
                'id' => $outbound->id,
                'orderType' => 'outbound',
            ])
        );
        $response->assertOk();

        $response = $this->signIn($user)->get(
            route('home.shipping-orders.edit-order-manually', [
                'id' => 'zxczxc',
            ])
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是数字', $content['message']);

        $response = $this->signIn($user)->get(
            route('home.shipping-orders.edit-order-manually', [
                'id' => '-2',
                'orderType' => 'outbound',
            ])
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->signIn($user)->get(
            route('home.shipping-orders.edit-order-manually', [
                'id' => $outbound->id,
                'orderType' => 'zxc',
            ])
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 order type 是无效的', $content['message']);

        $response = $this->signIn($user)->get(
            route('home.shipping-orders.edit-order-manually', [
                'id' => $outbound->id,
                'orderType' => 'return-order',
            ])
        );
        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
