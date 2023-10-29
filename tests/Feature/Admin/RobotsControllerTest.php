<?php

namespace Tests\Feature\Admin;

use App\Models\Robots;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人列表 - 成功
     * @group Robots
     */
    public function testRobotsListSuccess()
    {
        $robot = factory(Robots::class)->create();
        $query_list = ['warehouse_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robots.index", [$key => (string)$robot->{$key}]),
            )->assertStatus(200)
            ->assertSee($robot->id);
        }
    }
}
