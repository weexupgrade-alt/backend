<?php

namespace Tests\Feature\Console\Commands\Manuals\Incrementer;

use App\Models\SequenceRecord;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class RestoreSequenceRecordsCommandTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    public function testHandleWhenRestoreSequenceRecords()
    {
        // 准备测试数据
        $sequence1 = factory(SequenceRecord::class)->create([
            'key' => 'test_key1',
            'sequence_value' => 100,
            'persistent' => true
        ]);

        $sequence2 = factory(SequenceRecord::class)->create([
            'key' => 'test_key2',
            'sequence_value' => 50,
            'updated_at' => now()->startOfDay()->addHour()
        ]);

        // 模拟 Redis 数据
        Redis::connection('sequence')->set('SEQUENCE_test_key1', 90);
        Redis::connection('sequence')->set('SEQUENCE_test_key2', 60);

        // 执行命令
        $this->artisan('manuals:restore-sequence-records')
            ->expectsOutput('开始恢复序列数据')
            ->expectsOutput('共有 2 条数据需要恢复')
            ->expectsOutput('test_key2 skiped,db: 50,redis: 60')
            ->expectsOutput('序列恢复完成')
            ->assertExitCode(0);

        // 验证 Redis 更新
        $this->assertEquals(100, Redis::connection('sequence')->get('SEQUENCE_test_key1'));
        $this->assertEquals(60, Redis::connection('sequence')->get('SEQUENCE_test_key2'));

        // 清理 Redis key
        Redis::connection('sequence')->del('SEQUENCE_test_key1');
        Redis::connection('sequence')->del('SEQUENCE_test_key2');
    }
}
