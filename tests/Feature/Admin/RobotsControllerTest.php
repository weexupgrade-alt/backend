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
        $this->adminSignIn()->getJson(
            route("admin.robot.robots.index"),
        )->assertStatus(200);
    }
    /**
     * 创建机器人 - 成功
     * @group Robots
     */
    public function testRobotsCreateSuccess()
    {
        $postData = [
            'robot_sn' => $this->faker->word(),
            'warehouse_id' => 1,
            'description' => $this->faker->sentence(),
            'active' => $this->faker->boolean(),
        ];
        $this->adminSignIn()->postJson(
            route("admin.robot.robots.store"),
            $postData
        )->assertStatus(200);
        $this->assertEquals(1, Robots::count());
    }
    /**
     * 更新机器人 - 成功
     * @group Robots
     */
    public function testRobotsUpdateSuccess()
    {
        $robot = factory(Robots::class)->create();
        $updateData = [
            'robot_sn' => $this->faker->word(),
            'warehouse_id' => 1,
            'description' => $this->faker->sentence(),
            'active' => $this->faker->boolean(),
        ];
        $this->adminSignIn()->patchJson(
            route("admin.robot.robots.update", ['robot' => $robot->id]),
            $updateData
        )->assertStatus(200);
        $robotData = $robot->refresh()->toArray();
        $this->assertContains($updateData['robot_sn'], $robotData);
    }
    /**
     * 更新机器人 - 成功
     * @group Robots
     */
    public function testRobotsDeleteSuccess()
    {
        $robot = factory(Robots::class)->create();
        $this->adminSignIn()->deleteJson(
            route("admin.robot.robots.destroy", ['robot' => $robot->id])
        )->assertStatus(200);
        $this->assertEmpty(Robots::count());
    }
}
