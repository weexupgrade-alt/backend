<?php

namespace Tests\Feature\Admin;

use Tests\FeatureTestCase;
use App\Models\RobotToteTypes;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotToteTypesControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人料箱类型列表 - 成功
     * @group Robots
     */
    public function testRobotToteTypesListSuccess()
    {
        $this->adminSignIn()->getJson(
            route("admin.robot.robot-tote-types.index"),
        )->assertStatus(200);
    }
    /**
     * 创建机器人料箱类型 - 成功
     * @group Robots
     */
    public function testRobotToteTypesCreateSuccess()
    {
        $postData = [
            'name' => $this->faker->word(),
            'outer_length' => $this->faker->numberBetween(32, 100),
            'outer_width' => $this->faker->numberBetween(32, 100),
            'outer_height' => $this->faker->numberBetween(32, 100),
            'bin_count' => $this->faker->numberBetween(1, 32),
            'inner_length' => $this->faker->numberBetween(1, 32),
            'inner_width' => $this->faker->numberBetween(1, 32),
            'inner_height' => $this->faker->numberBetween(1, 32),
        ];
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-tote-types.store"),
            $postData
        )->assertStatus(200);
        $this->assertEquals(1, RobotToteTypes::count());
    }
    /**
     * 更新机器人料箱类型 - 成功
     * @group Robots
     */
    public function testRobotToteTypesUpdateSuccess()
    {
        $type = factory(RobotToteTypes::class)->create();
        $updateData = [
            'name' => $this->faker->word(),
            'outer_length' => $this->faker->numberBetween(32, 100),
            'outer_width' => $this->faker->numberBetween(32, 100),
            'outer_height' => $this->faker->numberBetween(32, 100),
            'bin_count' => $this->faker->numberBetween(1, 32),
            'inner_length' => $this->faker->numberBetween(1, 32),
            'inner_width' => $this->faker->numberBetween(1, 32),
            'inner_height' => $this->faker->numberBetween(1, 32),
        ];
        $this->adminSignIn()->patchJson(
            route("admin.robot.robot-tote-types.update", ['robot_tote_type' => $type->id]),
            $updateData
        )->assertStatus(200);
        $typeData = $type->refresh()->toArray();
        $this->assertContains($updateData['name'], $typeData);
    }
    /**
     * 更新机器人料箱类型 - 成功
     * @group Robots
     */
    public function testRobotToteTypesDeleteSuccess()
    {
        $type = factory(RobotToteTypes::class)->create();
        $this->adminSignIn()->deleteJson(
            route("admin.robot.robot-tote-types.destroy", ['robot_tote_type' => $type->id])
        )->assertStatus(200);
        $this->assertEmpty(RobotToteTypes::count());
    }
}
