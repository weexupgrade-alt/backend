<?php

namespace Http\Controllers\Admin;

use App\Services\Internal\DataCompass\DataCompassService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

class ActivityLogControllerTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock(DataCompassService::class, function ($mock) {
            $mock->shouldReceive('activityLogList')->withAnyArgs()->andReturn([
                'code' => '200',
                'data' => [],
                'message' => '操作成功',
            ]);
        });
    }


    /**
     * @group activityLogControllerTest-testList
     * @return void
     */
    public function testList(): void
    {
        $response = $this->adminSignIn()->json('get', 'admin/activity-logs/list', []);
        $response->assertStatus(400);

        $body = ['log_name' => 'abc', 'identifier' => 'SKU123'];
        $response = $this->adminSignIn()->json('get', 'admin/activity-logs/list', $body);
        $response->assertStatus(422);

        $body = ['log_name' => 'commodity', 'identifier' => 'SKU123'];
        $response = $this->adminSignIn()->json('get', 'admin/activity-logs/list', $body);
        $response->assertStatus(200);
    }
}
