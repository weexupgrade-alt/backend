<?php

namespace Tests\Feature\Admin;

use App\Warehouse;
use App\Models\Robot;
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
    public function testRobotListSuccess()
    {
        $robot = factory(Robot::class)->create();
        $query_list = ['warehouse_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robots.index", [$key => (string)$robot->{$key}]),
            )->assertStatus(200)
            ->assertSee($robot->id);
        }
    }

    /**
     * 获取机器人列表失败 - 仓库不支持
     * @group Robots
     */
    public function testRobotListWarehouseNotSupportFail()
    {
        $warehouse = factory(Warehouse::class)->create();
        $this->adminSignIn()->get(
            route("admin.robot.robots.index", ['warehouse_id' => $warehouse->id]),
        )->assertStatus(422)
        ->assertSee('\u8be5\u4ed3\u5e93\u4e0d\u652f\u6301\u673a\u5668\u4eba\u670d\u52a1'); // 该仓库不支持机器人服务
    }
}
