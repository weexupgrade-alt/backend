<?php

namespace Tests\Feature\Models;

use App\Models\RobotTote;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;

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
        RobotTote::occupy(1);
    }
}
