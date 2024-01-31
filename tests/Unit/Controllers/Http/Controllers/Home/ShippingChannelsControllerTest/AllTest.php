<?php

namespace Http\Controllers\Home\ShippingChannelsControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class AllTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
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
    public function testAll()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->get(route('home.shipping-channels.all'));
        $response->assertOk();

        $response = $this->get(route('home.shipping-channels.all', ['shipping_mark' => 'zxc']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('shipping mark 字符必须是 true 或 false', $content['message']);
    }
}
