<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Tests\old\TestCase;

class GetVolumeWeightTest extends TestCase
{
    public function testGetVolumeWeight()
    {
        // 测试正常情况
        $volume = 10;
        $volumeWeightParameter = 2;
        $expected = 5000;
        $result = Helper::getVolumeWeight($volume, $volumeWeightParameter);
        $this->assertEquals($expected, $result);

        // 测试体积为 0 的情况
        $volume = 0;
        $volumeWeightParameter = 2;
        $expected = 0;
        $result = Helper::getVolumeWeight($volume, $volumeWeightParameter);
        $this->assertEquals($expected, $result);

        // 测试参数为空的情况
        $volume = 10;
        $volumeWeightParameter = null;
        $expected = null;
        $result = Helper::getVolumeWeight($volume, $volumeWeightParameter);
        $this->assertEquals($expected, $result);
    }
}
