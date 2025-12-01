<?php

namespace Http\Controllers\Traits;

use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class PrintActionTest extends TestCase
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
    public function testPrintAction()
    {
        $user = User::query()->find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->signIn($user)->get(
            route(
                'home.commodities.print',
                [
                    'ids' => [
                        $commodity->id,
                    ],
                    'style' => 'Product85',
                ]
            )
        );
        $response->assertOk();

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.print',
                [
                    'style' => 'Product85',
                ]
            )
        );
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);
        $this->assertEquals('ids 字段必须填写', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.print',
                [
                    'ids' => 'asdasdasd',
                    'style' => 'Product85',
                ]
            )
        );
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);
        $this->assertEquals('ids 必须是个数组', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.print',
                [
                    'ids' => [
                        'asdasdasd'
                    ],
                    'style' => 'Product85',
                ]
            )
        );
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);
        $this->assertEquals('ids.0 必须是数字', $content['message']);

        $response = $this->signIn($user)->get(
            route(
                'home.commodities.print',
                [
                    'ids' => [
                        $commodity->id
                    ],
                    'style' => 'zxc',
                ]
            )
        );
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);
        $this->assertEquals('选定的 style 是无效的', $content['message']);
    }
}
