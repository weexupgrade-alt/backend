<?php

namespace Tests\Feature\Admin;

use Tests\FeatureTestCase;
use App\Models\RobotToteBins;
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
        $query_list = ['warehouse_id','tote_sn','type_id','active'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-totes.index", [$key => (string)$tote->{$key}]),
            )->assertStatus(200)
            ->assertSee($bin->id);
        }
    }

    /**
     * 查询机器人料箱 - 成功
     * @group Robots
     */
    public function testRobotTotesDetailSuccess()
    {
        $bin = factory(RobotToteBins::class)->create();
        $tote = $bin->tote;
        $this->adminSignIn()->get(
            route("admin.robot.robot-totes.detail", ['tote_sn' => $tote->tote_sn]),
        )->assertStatus(200)
        ->assertSee($bin->id);
    }

    /**
     * 查询机器人料箱 - 料箱不存在
     * @group Robots
     */
    public function testRobotTotesDetailNotExistFail()
    {
        $this->adminSignIn()->get(
            route("admin.robot.robot-totes.detail", ['tote_sn' => 'noneExist']),
        )->assertStatus(422)
        ->assertSeeText('\u672a\u627e\u5230\u6599\u7bb1'); // 未找到料箱
    }
    /**
     * 查询机器人料箱 - 料箱被禁用
     * @group Robots
     */
    public function testRobotTotesDetailNotActiveFail()
    {
        $bin = factory(RobotToteBins::class)->create();
        $tote = $bin->tote;
        $tote->active = false;
        $tote->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-totes.detail", ['tote_sn' => $tote->tote_sn]),
        )->assertStatus(422)
        ->assertSee('\u6599\u7bb1\u5df2\u88ab\u7981\u7528'); // 料箱已被禁用
    }

    /**
     * 查询机器人料箱 - 料箱被占用
     * @group Robots
     */
    public function testRobotTotesDetailOccupiedFail()
    {
        $bin = factory(RobotToteBins::class)->create();
        $tote = $bin->tote;
        $tote->occupied = true;
        $tote->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-totes.detail", ['tote_sn' => $tote->tote_sn]),
        )->assertStatus(422)
        ->assertSee('\u6599\u7bb1\u5df2\u88ab\u5360\u7528'); // 料箱已被占用
    }
}
