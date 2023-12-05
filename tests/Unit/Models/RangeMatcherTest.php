<?php

namespace Tests\Unit\Models;

use Tests\TestCase;
use App\RangeMatcher;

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
}
