<?php

namespace Tests\old\Unit\Models;

use App\RangeMatcher;
use Tests\old\TestCase;

class RangeMatcherTest extends TestCase
{
    /**
     * 测试 RangeMatch 的匹配范围
     */
    public function testMatchingRange()
    {
        $matcher = new RangeMatcher('600-609');
        $this->assertFalse($matcher->matching('006'));
        $this->assertTrue($matcher->matching('601'));
    }
    /**
     * 测试 RangeMatch 的匹配范围
     */
    public function testMatchingWordRange()
    {
        $matcher = new RangeMatcher('A0A-A0K');
        $this->assertTrue($matcher->matching('A0B'));
        $this->assertTrue($matcher->matching('A0J'));
        $this->assertFalse($matcher->matching('A0L'));
        $this->assertFalse($matcher->matching('A09'));
    }
    /**
     * 测试 RangeMatch 的无限大匹配
     */
    public function testMatchingInfinityRange()
    {
        $matcher = new RangeMatcher('0-INF)');
        $this->assertTrue($matcher->matching('99999999999'));
        $this->assertTrue($matcher->matching('1234567890'));
        $this->assertTrue($matcher->matching('0'));
        $this->assertFalse($matcher->matching('-1'));
    }
}
