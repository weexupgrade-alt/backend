<?php

namespace Tests\Commands\Ones\Incrementer;

use App\Models\SequenceRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;
use App\Console\Commands\Ones\Incrementer\SyncCacheSequenceToRedisAndTableCommand;
use Tests\TestCase;

class SyncCacheSequenceToRedisAndTableCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试同步命令是否正确执行
     *
     * @return void
     */
    public function testSyncCacheSequenceToRedisAndTable()
    {
        // 为测试准备数据
        $userId = '80000';
        $date = '250115';
        $namespacePrefix = 'inboundorder';
        $namespace = $namespacePrefix . $userId . $date;

        // 在 Redis 中插入测试数据
        $key = 'laravel:' . $userId . $date . 'warehouseentry';
        Redis::set($key, 1234);  // 模拟 Redis 中的序列值为 1234

        // 确保数据库中没有该条记录
        SequenceRecord::where('key', $namespace)->delete();

        // 执行命令
        $this->artisan(SyncCacheSequenceToRedisAndTableCommand::class)
             ->expectsOutput('序列同步完成')
             ->assertExitCode(0);

        // 断言：检查 Redis 是否更新了正确的值
        $updatedKey = \App\Incrementer::REDIS_PREFIX . $namespace;
        $this->assertEquals(1234, Redis::connection('sequence')->get($updatedKey));

        // 断言：检查数据库中是否创建了对应的记录
        $sequenceRecord = SequenceRecord::where('key', $namespace)->first();
        $this->assertNotNull($sequenceRecord);
        $this->assertEquals(1234, $sequenceRecord->sequence_value);
        $this->assertEquals(SequenceRecord::getDefaultExpireDays(), $sequenceRecord->expire_days);
        $this->assertFalse($sequenceRecord->persistent);
    }

    /**
     * 测试命令在没有匹配到正确模式时的行为
     *
     * @return void
     */
    public function testSyncCacheSequenceToRedisAndTableWithNoMatch()
    {
        // 插入没有匹配模式的 Redis 键
        $key = 'laravel:99999xxxxxxwarehouseentry';
        Redis::set($key, 5678);  // 模拟一个无效键值

        // 执行命令
        $this->artisan(SyncCacheSequenceToRedisAndTableCommand::class)
             ->expectsOutput('序列同步完成')
             ->assertExitCode(0);

        // 断言：Redis 中的值应该没有被改变
        $namespacePrefix = 'inboundorder';
        $namespace = $namespacePrefix . '99999' . 'xxxxxx';
        $this->assertNull(Redis::connection('sequence')->get($namespace));
    }

}
