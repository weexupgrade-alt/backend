<?php

namespace Tests\Feature\Admin;

use App\Models\RobotToteBins;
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
        $bin = factory(RobotToteBins::class)->create();
        $tote = $bin->tote;
        $query_list = ['warehouse_id','tote_sn','type_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-totes.index", [$key => (string)$tote->{$key}]),
            )->assertStatus(200)
            ->assertSee($bin->id);
        }
    }
}
