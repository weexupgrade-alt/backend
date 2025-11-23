<?php

namespace Tests\old\Unit\Helpers;

use App\Helper;
use Tests\old\TestCase;

/**
 * 尺寸取整单元测试
 */

class FixDimensionsTest extends TestCase
{
    /**
     * 测试取整方法
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testFixDimension()
    {
        $length = 1.1;
        $actual = Helper::fixDimension($length);
        $expected = 2.0;
        $this->assertEquals($expected, $actual);
    }

    /**
     * 测试长宽高取整
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testFixAllDimensions()
    {
        $length = 3.3;
        $width = 2.2;
        $height = 1.1;

        list($length, $width, $height) = Helper::fixAllDimensions($length, $width, $height, 'test');

        $this->assertEquals(4.0, $length);
        $this->assertEquals(3.0, $width);
        $this->assertEquals(2.0, $height);
    }

    /**
     * 测试长宽高取整
     * @test
     * @group Unit/Helpers
     * @return void
     */
    public function testOrderFixDimensions()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        \App\OutboundOrder::unsetEventDispatcher();
        $actual_length = 3.3;
        $actual_width = 2.2;
        $actual_height = 1.1;

        $outboundOrder = factory(\App\OutboundOrder::class)->create([
            'id' => 1,
            'warehouse_id' => 1,
        ]);
        $logPath = storage_path('logs/audit-dimension-fix.log');

        list($outboundOrder->actual_length, $outboundOrder->actual_width,  $outboundOrder->actual_height) = Helper::fixAllDimensions($actual_length, $actual_width, $actual_height, 'test-order', $outboundOrder);

        $this->assertEquals(4.0, $outboundOrder->length);
        $this->assertEquals(3.0, $outboundOrder->width);
        $this->assertEquals(2.0, $outboundOrder->height);

        $this->assertFileExists($logPath);
        $logContent = file_get_contents($logPath);
        $this->assertStringContainsString($outboundOrder->orderId, $logContent);
        $this->assertStringContainsString($outboundOrder->id, $logContent);
    }
}
