<?php

namespace App\Console\Commands\Sys\AsyncTask;

use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
// phpcs:ignoreFile
class QueueMonitorCommand extends Command
{
    protected $signature = 'queue:backlog-monitor {queue?} {--all : 监控所有队列} {--threshold=1000 : 告警阈值} {--alert-delay=20 : 告警延迟时间（分钟）}';
    protected $description = '监控 Redis 队列情况，支持监控所有队列并推送告警';

    /**
     * 队列状态缓存前缀
     */
    protected const CACHE_PREFIX = 'queue_monitor_';

    public function handle()
    {
        $queue = $this->argument('queue');
        $monitorAll = $this->option('all');
        $threshold = (int) $this->option('threshold');
        $alertDelay = (int) $this->option('alert-delay');

        if ($monitorAll || !$queue) {
            return $this->monitorAllQueues($threshold, $alertDelay);
        }

        return $this->monitorSingleQueue($queue, $threshold, $alertDelay);
    }

    /**
     * 监控所有队列
     */
    protected function monitorAllQueues(int $threshold, int $alertDelay): int
    {
        $environment = (string) App::environment();
        $horizonConfig = config('horizon.environments.' . $environment, []);

        if (empty($horizonConfig)) {
            $this->error("未找到环境 [{$environment}] 的队列配置");
            return 1;
        }

        $allQueues = $this->extractAllQueues($horizonConfig);
        $alertQueues = [];
        $totalQueues = count($allQueues);
        $totalPendingJobs = 0;

        $this->info("正在监控环境 [{$environment}] 下的 {$totalQueues} 个队列...\n");

        foreach ($allQueues as $queueName) {
            // 过滤 charge_schedule和 charge_schedule_make1
            if (in_array($queueName, ['charge_schedule', 'charge_schedule_make1'])){
                continue;
            }
            $stats = $this->getQueueStats($queueName);
            $totalPendingJobs += $stats['size'];

            $this->line("队列 [{$queueName}]:");
            $this->line("  Pending 任务数：{$stats['size']}");
            $this->line("  Delayed 任务数：{$stats['delayed']}");
            $this->line("  Reserved 任务数：{$stats['reserved']}");

            // 检查是否需要告警
            if ($stats['size'] > $threshold) {
                $shouldAlert = $this->shouldSendAlert($queueName, $stats['size'], $alertDelay, $environment);

                if ($shouldAlert) {
                    $alertQueues[] = [
                        'name' => $queueName,
                        'size' => $stats['size'],
                        'delayed' => $stats['delayed'],
                        'reserved' => $stats['reserved']
                    ];
                }
                $this->error("队列 {$queueName} 积压过多：{$stats['size']}");
            } else {
                // 队列正常，清除缓存状态
                $this->clearQueueBacklogStatus($queueName, $environment);
            }

            $this->line('');
        }

        // 发送告警通知
        if (!empty($alertQueues)) {
            $this->sendAlert($alertQueues, $threshold, $environment, $alertDelay);
        }

        // 显示总结信息
        $this->info("监控总结：");
        $this->line("  总队列数：{$totalQueues}");
        $this->line("  总等待任务数：{$totalPendingJobs}");
        $this->line("  告警队列数：" . count($alertQueues));

        return 0;
    }

    /**
     * 监控单个队列
     */
    protected function monitorSingleQueue(string $queue, int $threshold, int $alertDelay): int
    {
        $stats = $this->getQueueStats($queue);

        $this->info("Queue [{$queue}] 状态：");
        $this->line("  Pending 任务数：{$stats['size']}");
        $this->line("  Delayed 任务数：{$stats['delayed']}");
        $this->line("  Reserved 任务数：{$stats['reserved']}");

        if ($stats['size'] > $threshold) {
            $environment = (string) App::environment();
            $shouldAlert = $this->shouldSendAlert($queue, $stats['size'], $alertDelay, $environment);

            if ($shouldAlert) {
                $alertQueues = [[
                    'name' => $queue,
                    'size' => $stats['size'],
                    'delayed' => $stats['delayed'],
                    'reserved' => $stats['reserved']
                ]];

                $this->sendAlert($alertQueues, $threshold, $environment, $alertDelay);
            }

            $this->error("队列 {$queue} 积压过多：{$stats['size']}");
        } else {
            // 队列正常，清除缓存状态
            $this->clearQueueBacklogStatus($queue, (string) App::environment());
        }

        return 0;
    }

    /**
     * 从 Horizon 配置中提取所有队列名称
     */
    protected function extractAllQueues(array $horizonConfig): array
    {
        $queues = [];

        foreach ($horizonConfig as $config) {
            if (isset($config['queue']) && is_array($config['queue'])) {
                foreach ($config['queue'] as $queueName) {
                    if (!in_array($queueName, $queues)) {
                        $queues[] = $queueName;
                    }
                }
            }
        }

        sort($queues);
        return $queues;
    }

    /**
     * 获取队列统计信息
     */
    protected function getQueueStats(string $queue): array
    {
        return [
            'size' => Queue::size($queue),
            'delayed' => Redis::zcard("queues:{$queue}:delayed"),
            'reserved' => Redis::zcard("queues:{$queue}:reserved")
        ];
    }

    /**
     * 检查是否应该发送告警
     */
    protected function shouldSendAlert(string $queueName, int $currentSize, int $alertDelay, string $environment): bool
    {
        $cacheKey = self::CACHE_PREFIX . $environment . '_' . $queueName;
        $cachedData = Cache::get($cacheKey);

        $now = now();

        if (!$cachedData) {
            // 第一次发现积压，记录状态
            Cache::put($cacheKey, [
                'first_detected' => $now->timestamp,
                'last_size' => $currentSize,
                'last_check' => $now->timestamp
            ], now()->addHours(24)); // 缓存24小时

            $this->line("  首次检测到积压，开始计时...");
            return false;
        }

        // 检查积压时长是否超过阈值
        $backlogDuration = $now->timestamp - $cachedData['first_detected'];
        $backlogMinutes = $backlogDuration / 60;

        // 检查积压数量是否有显著变化（变化超过10%视为有变化）
        $sizeChangePercent = abs($currentSize - $cachedData['last_size']) / max($cachedData['last_size'], 1) * 100;
        $hasSignificantChange = $sizeChangePercent > 10;

        if ($hasSignificantChange) {
            // 积压数量有显著变化，重新开始计时
            Cache::put($cacheKey, [
                'first_detected' => $now->timestamp,
                'last_size' => $currentSize,
                'last_check' => $now->timestamp
            ], now()->addHours(24));

            $this->line("  积压数量变化 " . number_format($sizeChangePercent, 1) . "%，重新开始计时...");
            return false;
        }

        // 更新最后检查时间和大小
        $cachedData['last_size'] = $currentSize;
        $cachedData['last_check'] = $now->timestamp;

        // 检查是否达到告警条件
        if ($backlogMinutes >= $alertDelay) {
            $this->line("  积压持续 " . number_format($backlogMinutes, 1) . " 分钟，触发告警");
            return true;
        } else {
            $this->line("  积压持续 " . number_format($backlogMinutes, 1) . "/{$alertDelay} 分钟");
        }

        // 更新缓存
        Cache::put($cacheKey, $cachedData, now()->addHours(24));

        return false;
    }

    /**
     * 清除队列积压状态
     */
    protected function clearQueueBacklogStatus(string $queueName, string $environment): void
    {
        $cacheKey = self::CACHE_PREFIX . $environment . '_' . $queueName;
        $cachedData = Cache::get($cacheKey);

        if ($cachedData) {
            Cache::forget($cacheKey);
            $this->line("  队列恢复正常，清除积压状态");
        }
    }

    /**
     * 发送告警通知
     */
    protected function sendAlert(array $alertQueues, int $threshold, string $environment, int $alertDelay): void
    {
        $message = "队列积压告警\n\n";
        $message .= "环境：{$environment}\n";
        $message .= "告警阈值：{$threshold}\n";
        $message .= "积压持续时间：{$alertDelay} 分钟\n";
        $message .= "告警时间：" . now()->format('Y-m-d H:i:s') . "\n\n";
        $message .= "积压队列详情：\n";

        foreach ($alertQueues as $queue) {
            $message .= "• 队列：{$queue['name']}\n";
            $message .= "  Pending 任务：{$queue['size']}\n";
            $message .= "  Delayed 任务：{$queue['delayed']}\n";
            $message .= "  Reserved 任务：{$queue['reserved']}\n\n";
        }

        $message .= "以上队列积压已持续超过 {$alertDelay} 分钟且无明显变化\n";
        $message .= "请及时检查对应队列工作是否正常";
        Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
        $this->info("飞书已通知");
    }
}
