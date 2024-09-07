<?php

namespace Tests\Unit;

use App\Incrementer;
use Tests\TestCase;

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
        $id = Incrementer::nextVal($this->namespace);
        $this->assertEquals($id, 1);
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
}
