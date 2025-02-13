<?php

namespace App\Console\Commands\Manuals\Incrementer;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Redis;
use App\Models\SequenceRecord;
use Carbon\Carbon;

class RestoreSequenceRecordsCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'manuals:restore-sequence-records {--days= : 恢复多少天内的数据}';

    protected $description = '将 sequence_records 表的(部分)序列恢复到 Redis 中';

    /**
     * @desc 迁移pg中的sequences到redis
     * @return void
     */
    public function handle(): void
    {

        $this->line('开始恢复序列数据');

        $days = intval($this->option('days'));
        // 先同步持久化数据 产品条码序列
        $query = SequenceRecord::query()->where('persistent', true);

        if ($days) {
            $query->orWhere('updated_at', '>', Carbon::now()->subDays($days));
            $this->line("恢复持久化与 {$days} 天内的数据");
        } else {
            $query->orWhere('updated_at', '>', Carbon::now()->startOfDay());
            $this->line("恢复持久化与当天的序列");
        }

        $count = $query->count();
        $this->line("共有 {$count} 条数据需要恢复");

        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $bar = $this->output->createProgressBar($count);
        $bar->start();

        try {
            $query->chunk(100, function ($sequences) use (&$bar) {
                $sequences->map(function ($sequence) use (&$bar) {
                    $key = \App\Incrementer::REDIS_PREFIX . $sequence->key;
                    $redisValue = Redis::connection('sequence')->get($key);
                    // 当数据库的值比 redis 的值大时，才更新
                    if ($sequence->sequence_value > $redisValue) {
                        Redis::connection('sequence')->set($key, $sequence->sequence_value);
                    } else {
                        $this->line('');
                        $this->info($sequence->key . ' skiped,' . 'db: ' . $sequence->sequence_value . ',redis: ' . $redisValue);
                    }
                    $bar->advance();
                });
            });
            $bar->finish();
        } catch (\Exception $e) {
            dd($e->getMessage());
        }
        $bar->finish();
        $this->line('');
        $this->line('序列恢复完成');
    }
}
