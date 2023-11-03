<?php

namespace Tests\Feature\Models;

use Tests\FeatureTestCase;
use App\Models\RobotToteBins;
use Database\Seeders\TestingSeeder;

class RobotToteBinsTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试占用料箱格时，料箱被禁用
     * @group Robots
     */
    public function testOccupyWithDisabledTote()
    {
        $bin = factory(RobotToteBins::class)->create();
        $bin->tote->active = false;
        $bin->tote->save();
        $this->expectExceptionMessage('料箱已被禁用');
        RobotToteBins::occupy($bin->id);
    }
    /**
     * 测试占用料箱格时，料箱被禁用
     * @group Robots
     */
    public function testOccupyWithOccupiedToteBin()
    {
        $bin = factory(RobotToteBins::class)->create();
        $bin->occupied = true;
        $bin->save();
        $this->expectExceptionMessage('料箱格已被占用');
        RobotToteBins::occupy($bin->id);
    }
}
