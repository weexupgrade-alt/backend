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
        $bin = factory(RobotToteBins::class)->create();
        $query_list = ['tote_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-tote-bins.index", [$key => (string)$bin->{$key}]),
            )->assertStatus(200)
            ->assertSee($bin->id);
        }
    }
}
