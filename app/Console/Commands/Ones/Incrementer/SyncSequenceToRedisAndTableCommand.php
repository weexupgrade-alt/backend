<?php

namespace App\Console\Commands\Ones\Incrementer;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use App\Models\SequenceRecord;

class SyncSequenceToRedisAndTableCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:incrementer:sync-sequence-to-redis-and-table';

    protected $description = '同步pg中的sequences到 redis 和 sequence_records 表';

    private $persistentPrefix = 'commodity'; // 持久化的前缀

    /**
     * @desc 迁移pg中的sequences到redis
     * @return void
     */
    public function handle(): void
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $this->line('开始同步序列数据');

        $count = DB::select("SELECT count(*) as total FROM pg_class c WHERE c.relkind = 'S' ")[0]->total;

        $bar = $this->output->createProgressBar($count);

        $bar->start();
        $prefix = \App\Incrementer::REDIS_PREFIX;
        try {
            DB::table('pg_class')->where('relkind', 'S')->orderBy('oid')->chunk(100, function ($sequences) use (&$bar, $prefix) {
                $sequences->map(function ($sequence) use (&$bar, $prefix) {

                    if (SequenceRecord::shouldSkip($sequence->relname)) {
                        $this->info($sequence->relname . ' skiped');
                        $bar->advance();
                        return;
                    }
                    $sequenceData = DB::table('pg_sequences')->where('sequencename', $sequence->relname)->get();
                    $lastValue = $sequenceData[0]->last_value;
                    if (!$lastValue) {
                        $this->warn($sequence->relname . ' last_value is null');
                        $bar->advance();
                        return;
                    }
                    $key = $prefix . $sequence->relname;
                    Redis::connection('sequence')->set($key, $lastValue);
                    SequenceRecord::updateOrCreate(
                        ['key' => $sequence->relname],
                        [
                            'sequence_value' => $lastValue,
                            'persistent' => SequenceRecord::isPersistent($sequence->relname),
                            'expire_days' => SequenceRecord::getDefaultExpireDays(),
                        ]
                    );

                    $bar->advance();
                });
            });
        } catch (\Exception $e) {
            dd($e->getMessage());
        }
        $bar->finish();
        $this->line('');
        $this->line('序列同步完成');
    }
}
