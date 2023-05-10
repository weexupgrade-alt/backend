<?php

namespace Tests\Unit\Helpers;

use Tests\TestCase;
use App\Helper;

/**
 *
 * 尺寸校正单元测试
 *
 */

class DimensionsCorrectionTest extends TestCase
{
    /**
     * 正确的长宽高返回true
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function it_should_return_true_when_the_dimensions_are_correct()
    {
        $result = Helper::isDimensionsCorrect(3, 2, 1);
        $this->assertTrue($result);
    }

    /**
     * 错误的长宽高顺序应该返回false
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function it_should_return_false_when_the_dimensions_are_incorrect()
    {
        $result = Helper::isDimensionsCorrect(1, 2, 3);
        $this->assertFalse($result);
    }

    /**
     * 将长宽高进行排序并返回
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function it_should_return_the_dimensions_in_the_correct_order()
    {
        $result = Helper::dimensionsCorrect(1, 2, 3);
        $this->assertEquals([3,2,1], $result);
    }
}
