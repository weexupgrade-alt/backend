<?php

namespace Tests\Feature\Models;

use App\Models\RobotTotes;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;

class RobotTotesTest extends FeatureTestCase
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
        RobotTotes::occupy(1);
    }
}
