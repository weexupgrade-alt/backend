<?php

namespace Tests\Feature\Admin;

use Tests\FeatureTestCase;
use App\Models\RobotTotes;
use App\Models\RobotToteTypes;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotTotesControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人料箱列表 - 成功
     * @group Robots
     */
    public function testRobotTotesListSuccess()
    {
        $this->adminSignIn()->getJson(
            route("admin.robot.robot-totes.index"),
        )->assertStatus(200);
    }
    /**
     * 创建机器人料箱 - 成功
     * @group Robots
     */
    public function testRobotTotesCreateSuccess()
    {
        $type = factory(RobotToteTypes::class)->create();
        $postData = [
            'tote_sn' => $this->faker->word(),
            'type_id' => $type->id,
            'warehouse_id' => 1,
            'active' => $this->faker->boolean(),
            'description' => $this->faker->sentence(),
        ];
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-totes.store"),
            $postData
        )->assertStatus(200);
        $this->assertEquals(1, RobotTotes::count());
    }
    /**
     * 更新机器人料箱 - 成功
     * @group Robots
     */
    public function testRobotTotesUpdateSuccess()
    {
        $tote = factory(RobotTotes::class)->create();
        $updateData = [
            'tote_sn' => $this->faker->word(),
            'warehouse_id' => 1,
            'active' => $this->faker->boolean(),
            'description' => $this->faker->sentence(),
        ];
        $this->adminSignIn()->patchJson(
            route("admin.robot.robot-totes.update", ['robot_tote' => $tote->id]),
            $updateData
        )->assertStatus(200);
        $toteData = $tote->refresh()->toArray();
        $this->assertContains($updateData['tote_sn'], $toteData);
    }
    /**
     * 更新机器人料箱 - 成功
     * @group Robots
     */
    public function testRobotTotesDeleteSuccess()
    {
        $tote = factory(RobotTotes::class)->create();
        $this->adminSignIn()->deleteJson(
            route("admin.robot.robot-totes.destroy", ['robot_tote' => $tote->id])
        )->assertStatus(200);
        $this->assertEmpty(RobotTotes::count());
    }
}
