<?php

namespace Tests\Unit;

use App\Incrementer;
use App\Jobs\SequenceRecordJob;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

/**
 * 测试序列生成器
 *
 */
class IncrementerTest extends TestCase
{
    private $namespace = 'IncrementerTest';

    public function setUp(): void
    {
        parent::setUp();
        $this->namespace .= (string)time(); // 每次测试前都加上时间戳，避免冲突
    }

    public function testNextVal()
    {
        Queue::fake();
        $id = Incrementer::nextVal($this->namespace);
        $this->assertEquals($id, 1);
        Queue::assertPushedOn('sequence', SequenceRecordJob::class);
    }

    public function testNextValFromDb()
    {
        $id = Incrementer::nextValFromDB($this->namespace);
        $this->assertEquals($id, 2);
    }

    public function testNextValFromRedis()
    {
        $id = Incrementer::nextValFromRedis($this->namespace);
        $this->assertEquals($id, 2);
    }

    public function testNextValFromRedisSameAsDb()
    {
        $nextValFromDB = Incrementer::nextValFromDB($this->namespace);
        $nextValFromRedis = Incrementer::nextValFromRedis($this->namespace);

        $this->assertEquals($nextValFromDB, $nextValFromRedis);
    }

    public function testNextValFromRedisDiffAsDb()
    {
        $nextValFromDB = Incrementer::nextValFromRedis($this->namespace);
        $nextValFromRedis = Incrementer::nextValFromRedis($this->namespace);
        $nextValFromRedis = Incrementer::nextValFromRedis($this->namespace);

        $this->assertNotEquals($nextValFromDB, $nextValFromRedis);
    }

    public function testAlertValue()
    {
        $value = mt_rand(1, Incrementer::ALERT_VALUE - 1);
        $this->assertFalse(Incrementer::shouldAlert($value));
        $value = mt_rand(Incrementer::ALERT_VALUE, Incrementer::MAX_VALUE);
        $this->assertTrue(Incrementer::shouldAlert($value));
    }

    public function testPadLength()
    {
        $oldPadLength = 3;
        $padLength = Incrementer::padLength($oldPadLength);

        $value = mt_rand(1, Incrementer::ALERT_VALUE - 1);
        $this->assertFalse(Incrementer::shouldAlert($value));
        $value = mt_rand(Incrementer::ALERT_VALUE, Incrementer::MAX_VALUE);
        $this->assertTrue(Incrementer::shouldAlert($value));
    }

    /**
     * 测试 padLength 方法在生效日期前返回原长度
     */
    public function testPadLengthBeforeActiveDate()
    {
        // 设置测试时间为生效日期前一天
        Carbon::setTestNow('2025-05-25 23:59:59');

        $oldLength = 3;
        $result = Incrementer::padLength($oldLength);

        $this->assertEquals($oldLength, $result);
    }

    /**
     * 测试 padLength 方法在生效日期当天返回新长度
     */
    public function testPadLengthOnActiveDate()
    {
        // 设置测试时间为生效日期零点
        Carbon::setTestNow('2025-05-26 00:00:00');

        $oldLength = 3;
        $result = Incrementer::padLength($oldLength);

        $this->assertEquals(Incrementer::PAD_LENGTH, $result);
    }

    /**
     * 测试 padLength 方法在生效日期后返回新长度
     */
    public function testPadLengthAfterActiveDate()
    {
        // 设置测试时间为生效日期后一天
        Carbon::setTestNow('2025-05-27 00:00:00');

        $oldLength = 3;
        $result = Incrementer::padLength($oldLength);

        $this->assertEquals(Incrementer::PAD_LENGTH, $result);
    }

    /**
     * 测试 padLength 方法在不同输入长度下的返回值
     */
    public function testPadLengthWithDifferentInputs()
    {
        // 生效日期前
        Carbon::setTestNow('2025-05-25');
        $this->assertEquals(3, Incrementer::padLength(3));
        $this->assertEquals(5, Incrementer::padLength(5));

        // 生效日期后
        Carbon::setTestNow('2025-05-26');
        $this->assertEquals(Incrementer::PAD_LENGTH, Incrementer::padLength(3));
        $this->assertEquals(Incrementer::PAD_LENGTH, Incrementer::padLength(5));
    }

    protected function tearDown(): void
    {
        // 清除 Carbon 的测试时间设置
        Carbon::setTestNow();
        // parent::tearDown();
    }
}
