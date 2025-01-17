<?php

namespace App\Console\Commands\Sys;

use App\Models\SequenceRecord;
use App\Services\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class SequenceSyncCheckCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:sequence-sync-check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '每小时检查一次序列是否同步';

    private $subMinutes = 10; // 检查10分钟之前的记录，避免和序列同步的异步任务产生冲突
    private $limit = 100; // 检查100条记录

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $timePoint = Carbon::now()->subMinutes($this->subMinutes);
        $prefix = \App\Incrementer::REDIS_PREFIX;

        $sequenceRecords = $this->getSequenceRecords($timePoint);
        $errors = $this->checkSequences($sequenceRecords, $prefix);

        $this->sendNotification($errors);
    }

    /**
     * 获取 $timePoint 之前的序列记录
     *
     * @param Carbon $timePoint
     * @return \Illuminate\Support\Collection
     */
    public function getSequenceRecords(Carbon $timePoint)
    {
        return SequenceRecord::where('updated_at', '<', $timePoint)
            ->orderBy('updated_at', 'desc')
            ->limit($this->limit)
            ->cursor();
    }

    /**
     * 检查序列记录是否和 Redis 同步
     *
     * @param \Illuminate\Support\Collection $sequenceRecords
     * @param string $prefix
     * @return array
     */
    public function checkSequences($sequenceRecords, $prefix)
    {
        $errors = [];

        foreach ($sequenceRecords as $sequenceRecord) {
            $this->info("Checking sequence: {$sequenceRecord->key}");

            $redisKey = $prefix . $sequenceRecord->key;
            $redisValue = $this->getRedisValue($redisKey);

            if (!$redisValue) {
                $errors[] = "Redis 序列 {$redisKey} 不存在";
                continue;
            }

            if ($sequenceRecord->sequence_value != $redisValue) {
                $errors[] = "Redis 序列 {$redisKey} 和数据库不同步";
            }
        }

        return $errors;
    }

    /**
     * 从 Redis 中读取序列值
     *
     * @param string $redisKey
     * @return string|null
     */
    public function getRedisValue($redisKey)
    {
        return Redis::connection('sequence')->get($redisKey);
    }

    /**
     * 发送飞书通知，并打印日志
     *
     * @param array $errors
     * @return void
     */
    public function sendNotification(array $errors)
    {
        $info = empty($errors)
            ? "序列同步检查结果 ： **正常 ** "
            : "序列同步检查出错，错误信息<br>" . implode("<br>", $errors);

        $this->info($info);
        Feishu::sendNotifyText($info);
    }
}
