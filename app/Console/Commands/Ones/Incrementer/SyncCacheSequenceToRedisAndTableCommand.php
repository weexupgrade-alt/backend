<?php

namespace App\Console\Commands\Ones\Incrementer;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use App\Models\SequenceRecord;

class SyncCacheSequenceToRedisAndTableCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:incrementer:sync-cache-sequence-to-redis-and-table';

    protected $description = '同步头程序列到 redis 和 sequence_records 表';

    /**
     * @return void
     */
    public function handle(): void
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $this->line('开始同步头程序列数据');

        $namespacePrefix = 'inboundorder';
        // 执行 Redis SCAN 命令
        $cursor = '0';  // 初始游标
        $pattern = '*warehouseentry';  // 查找以 warehouseentry 结尾的所有键
        $keys = [];
        // 使用 SCAN 命令遍历所有键
        do {
            // scan() 返回一个数组，第一个元素是新的游标，第二个元素是匹配的键
            list($cursor, $matches) = Redis::scan($cursor, 'MATCH', $pattern);

            // 将当前扫描到的匹配键添加到结果数组中
            $keys = array_merge($keys, $matches);
        } while ($cursor !== '0');  // 如果游标返回为 '0'，表示扫描完成

        $count = count($keys);


        $prefix = \App\Incrementer::REDIS_PREFIX;


        $bar = $this->output->createProgressBar($count);

        $bar->start();

        \DB::transaction(function () use (&$bar, $keys, $prefix, $namespacePrefix) {
            foreach ($keys as $key) {
                $pattern = '/^laravel:(\d{5})(\d{6})warehouseentry$/';
                // 使用 preg_match 执行匹配
                if (preg_match($pattern, $key, $matches)) {
                    // $matches[1] 是用户ID，$matches[2] 是日期
                    $userId = $matches[1];
                    $date = $matches[2];
                    $namespace = $namespacePrefix . $userId . $date;
                    $lastValue = intval(Redis::get($key));
                    $key = $prefix . $namespace;
                    Redis::connection('sequence')->set($key, $lastValue);
                    SequenceRecord::updateOrCreate(
                        ['key' => $namespace],
                        [
                            'sequence_value' => $lastValue,
                            'persistent' => SequenceRecord::isPersistent($namespace),
                            'expire_days' => SequenceRecord::getDefaultExpireDays(),
                        ]
                    );
                    $bar->advance();
                } else {
                    $this->info('key：' . $key);
                    $this->error('匹配失败');
                }
            }
        });
        $bar->finish();
        $this->line('');
        $this->line('序列同步完成');
    }
}
