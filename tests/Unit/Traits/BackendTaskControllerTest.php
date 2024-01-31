<?php

namespace Tests\Unit\Traits;

use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BackendTaskControllerTest extends TestCase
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
     * @group api-params-validate-query-1
     * @return void
     */
    public function testDetails()
    {
        $user = User::query()->find(80000);
        $this->signIn($user);

        $response = $this->getJson(route('home.backend-task.details', ['id' => 'asd']));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }
}
