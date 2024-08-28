<?php

namespace Tests\Commands\Ones\Incrementer;

use App\Console\Commands\Ones\Incrementer\SyncSequenceToRedisCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class SyncSequenceToRedisCommandTest extends TestCase
{
    public function testHandle()
    {
        $sequences = collect([
            (object)['relname' => 'sequence1'],
            (object)['relname' => 'sequence2'],
        ]);

        $pgSequences = collect([
            (object)['last_value' => 100],
            (object)['last_value' => 200],
        ]);

        DB::shouldReceive('select')
            ->once()
            ->with("SELECT count(*) as total FROM pg_class c WHERE c.relkind = 'S' ")
            ->andReturn([(object)['total' => 2]]);

        DB::shouldReceive('table->where->orderBy->chunk')
            ->once()
            ->andReturnUsing(function ($chunkSize, $callback) use ($sequences) {
                $callback($sequences);
                return true;
            });

        DB::shouldReceive('table->where->get')
            ->twice()
            ->andReturn($pgSequences);

        Redis::shouldReceive('set')
            ->twice()
            ->withArgs(function ($key, $value) {
                return in_array($key, [
                    \App\Incrementer::REDIS_PREFIX . 'sequence1',
                    \App\Incrementer::REDIS_PREFIX . 'sequence2',
                ]) && in_array($value, [100, 200]);
            });

        $this->artisan(SyncSequenceToRedisCommand::class)
            ->expectsOutput('开始同步序列数据')
            ->expectsOutput('序列同步完成')
            ->assertExitCode(0);
    }
}
