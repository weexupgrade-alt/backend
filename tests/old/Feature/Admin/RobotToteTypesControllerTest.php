<?php

namespace Tests\Feature\Admin;

use App\Models\RobotToteType;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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
    public function testRobotToteTypeListSuccess()
    {
        $type = factory(RobotToteType::class)->create();
        $query_list = ['name'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-tote-types.index", [$key => (string)$type->{$key}]),
            )->assertStatus(200)
            ->assertSee($type->id);
        }
    }
}
