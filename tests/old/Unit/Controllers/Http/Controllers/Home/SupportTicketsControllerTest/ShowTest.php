<?php

namespace Http\Controllers\Home\SupportTicketsControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class ShowTest extends TestCase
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
    public function testShow()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->getJson(route('home.support-tickets.show', ['support_ticket' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('support ticket 必须是个整数', $content['message']);
    }
}
