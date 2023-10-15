<?php

namespace Tests\Feature\Admin;

use Tests\FeatureTestCase;
use App\Models\RobotTotes;
use App\Models\RobotToteBins;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotToteBinsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人料箱格列表 - 成功
     * @group Robots
     */
    public function testRobotToteBinsListSuccess()
    {
        $this->adminSignIn()->getJson(
            route("admin.robot.robot-tote-bins.index"),
        )->assertStatus(200);
    }
    /**
     * 创建机器人料箱格 - 成功
     * @group Robots
     */
    public function testRobotToteBinsCreateSuccess()
    {
        $tote = factory(RobotTotes::class)->create();
        $postData = [
            'tote_id' => $tote->id,
            'type_id' => $tote->type_id,
            'warehouse_id' => 1,
            'inner_length' => $this->faker->numberBetween(1, 32),
            'inner_width' => $this->faker->numberBetween(1, 32),
            'inner_height' => $this->faker->numberBetween(1, 32),
            'color' => $this->faker->word(),
            'label_sn' => $this->faker->numerify('T######'),
        ];
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-tote-bins.store"),
            $postData
        )->assertStatus(200);
        $this->assertEquals(1, RobotToteBins::count());
    }
    /**
     * 更新机器人料箱格 - 成功
     * @group Robots
     */
    public function testRobotToteBinsUpdateSuccess()
    {
        $bin = factory(RobotToteBins::class)->create();
        $updateData = [
            'warehouse_id' => 1,
            'inner_length' => $this->faker->numberBetween(1, 32),
            'inner_width' => $this->faker->numberBetween(1, 32),
            'inner_height' => $this->faker->numberBetween(1, 32),
            'color' => $this->faker->word(),
            'label_sn' => $this->faker->numerify('T######'),
        ];
        $this->adminSignIn()->patchJson(
            route("admin.robot.robot-tote-bins.update", ['robot_tote_bin' => $bin->id]),
            $updateData
        )->assertStatus(200);
        $binData = $bin->refresh()->toArray();
        $this->assertContains($updateData['label_sn'], $binData);
    }
    /**
     * 更新机器人料箱格 - 成功
     * @group Robots
     */
    public function testRobotToteBinsDeleteSuccess()
    {
        $tote = factory(RobotToteBins::class)->create();
        $this->adminSignIn()->deleteJson(
            route("admin.robot.robot-tote-bins.destroy", ['robot_tote_bin' => $tote->id])
        )->assertStatus(200);
        $this->assertEmpty(RobotToteBins::count());
    }
}
