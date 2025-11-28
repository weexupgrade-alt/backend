<?php

namespace Tests\Feature\Models;

use App\Models\RobotTote;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class RobotToteTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试占用料箱格时,未找到料箱
     * @group Robots
     */
    public function testOccupyWithNullTote()
    {
        $this->expectExceptionMessage('未找到料箱');
        RobotTote::occupy(1, 1);
    }
    /**
     * 测试占用料箱格时,料箱不属于该仓库
     * @group Robots
     */
    public function testOccupyWithWrongWarehouseTote()
    {
        $tote = factory(RobotTote::class)->create();
        $this->expectExceptionMessage('料箱不属于该仓库');
        RobotTote::occupy($tote->id, 100);
    }
}
