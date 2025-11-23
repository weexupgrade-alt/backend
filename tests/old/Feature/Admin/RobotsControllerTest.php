<?php

namespace Tests\Feature\Admin;

use App\Models\Robot;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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

    /**
     * 修改仓库支持机器人 - 成功
     * @group Robots
     */
    public function testWarehouseSupportRobotServiceSuccess()
    {
        $warehouse = factory(Warehouse::class)->create();
        $this->assertFalse($warehouse->refresh()->has_robot_service);
        $this->adminSignIn()->patchJson(
            route("admin.warehouse-address.update", ['warehouse_address' => $warehouse->id]),
            [
                'code' => $warehouse->code,
                'country' => 'US',
                'contact_name' => $warehouse->contact_name,
                'phone' => $warehouse->phone,
                'postal_code' => $warehouse->postal_code,
                'state' => $warehouse->state,
                'city' => $warehouse->city,
                'street1' => $warehouse->street1,
                'street2' => null,
                'type' => $warehouse->type,
                'gmt_offset' => $warehouse->gmt_offset,
                'active' => true,
                'id' => $warehouse->id,
                'has_robot_service' => true
            ]
        )->assertStatus(200);
        $this->assertTrue($warehouse->refresh()->has_robot_service);
    }
}
