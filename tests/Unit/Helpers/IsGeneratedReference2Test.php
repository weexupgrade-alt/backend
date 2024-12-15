<?php

namespace Tests\Unit\Helpers;

use App\Helper;
use App\OutboundOrderDelivery;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

/**
 * 尺寸取整单元测试
 */

class IsGeneratedReference2Test extends TestCase
{
    use WithFaker;

    /**
     * 非系统生成
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testFalse()
    {
        $userId = 80000;
        $orderType = 'bill_to_third';
        $test = $this->faker->word();
        $this->assertFalse(Helper::isGeneratedReference2($test, $userId, $orderType));
    }

    /**
     * 由系统生成
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testTrue()
    {
        $userId = 80000;
        $orderType = 'bill_to_third';
        $test = OutboundOrderDelivery::calcRef2($userId, $orderType);
        $this->assertTrue(Helper::isGeneratedReference2($test, $userId, $orderType));
    }
}
