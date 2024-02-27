<?php

namespace Http\Controllers\Home\OnlineChargeControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class SearchTest extends TestCase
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
        });
    }

    /**
     * @test
     * @group api-params-validate-query
     * @return void
     */
    public function testSearch()
    {
        $user = User::query()->find(80000);
        $response = $this->signIn($user)->get(route('home.online-charge.search'));
        $response->assertOk();
        $response = $this->signIn($user)->get(
            route(
                'home.online-charge.search',
                ['paymentId' => '1234567890']
            )
        );
        $response->assertOk();
        $response = $this->signIn($user)->get(
            route(
                'home.online-charge.search',
                ['paymentId' => '#@$asd__--123']
            )
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('payment id 必须全部由字母、数字、中划线或下划线字符构成', $content['message']);
    }
}
