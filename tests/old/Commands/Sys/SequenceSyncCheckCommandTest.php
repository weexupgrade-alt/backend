<?php

namespace Tests\Commands\Sys;

use App\Models\SequenceRecord;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\old\TestCase;

class SequenceSyncCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
    }
    /**
     * 测试序列同步检查
     *
     * @return void
     */
    public function testSequenceSyncCheckSuccess()
    {
        // 创建测试数据
        factory(SequenceRecord::class)->create(['key' => 'test_key', 'sequence_value' => 10, 'updated_at' => Carbon::now()->subMinutes(15)]);

        $mockRedisConnection = Mockery::mock('Illuminate\Redis\Connections\Connection');
        $mockRedisConnection->shouldReceive('get')
            ->once()
            ->with('SEQUENCE_test_key')->andReturn(10);

        Redis::shouldReceive('connection')
            ->once()
            ->with('sequence')
            ->andReturn($mockRedisConnection);

        // 执行命令
        $this->artisan('sys:sequence-sync-check');
    }

    /**
     * 测试序列同步检查失败
     *
     * @return void
     */
    public function testSequenceSyncCheckFailed()
    {
        // 创建测试数据
        factory(SequenceRecord::class)->create(['key' => 'test_key', 'sequence_value' => 9, 'updated_at' => Carbon::now()->subMinutes(15)]);

        $mockRedisConnection = Mockery::mock('Illuminate\Redis\Connections\Connection');
        $mockRedisConnection->shouldReceive('get')
            ->once()
            ->with('SEQUENCE_test_key')->andReturn(10);

        Redis::shouldReceive('connection')
            ->once()
            ->with('sequence')
            ->andReturn($mockRedisConnection);
        // 执行命令
        $this->artisan('sys:sequence-sync-check');
    }
}
