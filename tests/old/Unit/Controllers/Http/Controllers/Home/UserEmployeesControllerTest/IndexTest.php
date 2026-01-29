<?php

namespace Http\Controllers\Home\UserEmployeesControllerTest;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class IndexTest extends TestCase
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
    public function testIndex()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->get(route('home.user-employees.index'));
        $response->assertOk();

        $response = $this->get(route('home.user-employees.index', [
            'id' => 'zxc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('id 必须是数字', $content['message']);
    }
}
