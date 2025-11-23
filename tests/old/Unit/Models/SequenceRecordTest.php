<?php

namespace Tests\old\Unit\Models;

use App\Models\SequenceRecord;
use Tests\old\TestCase;

class SequenceRecordTest extends TestCase
{
    /**
     * 测试 isPersistent 方法：命名空间需要持久化
     */
    public function testIsPersistent()
    {
        // 符合持久化前缀的命名空间
        $this->assertTrue(SequenceRecord::isPersistent('commodity_barcode'));
        $this->assertTrue(SequenceRecord::isPersistent('commodity123'));

        // 不符合持久化前缀的命名空间
        $this->assertFalse(SequenceRecord::isPersistent('product123'));
        $this->assertFalse(SequenceRecord::isPersistent('order_id'));
    }

    /**
     * 测试 shouldSkip 方法：命名空间需要跳过
     */
    public function testShouldSkip()
    {
        // 符合跳过后缀的命名空间
        $this->assertTrue(SequenceRecord::shouldSkip('users_id_seq'));
        $this->assertTrue(SequenceRecord::shouldSkip('orders_seq'));

        // 不符合跳过后缀的命名空间
        $this->assertFalse(SequenceRecord::shouldSkip('commodity_barcode'));
        $this->assertFalse(SequenceRecord::shouldSkip('product_seq_custom'));
    }

    /**
     * 测试 getDefaultExpireDays 方法：获取默认过期天数
     */
    public function testGetDefaultExpireDays()
    {
        $this->assertEquals(0, SequenceRecord::getDefaultExpireDays());
    }
}
