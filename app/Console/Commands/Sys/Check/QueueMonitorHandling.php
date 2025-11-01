<?php

namespace App\Console\Commands\Sys\Check;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;
use Illuminate\Support\Facades\Artisan;

/**
 * 基于Horizon队列监控辅助脚本
 *      1. 删除指定Job名称的消息
 *          sys:queue:check-monitor-handling --action=delete-job --queue=message --job-name=App\\Jobs\\SendMessage --save=true
 *      2. 删除指定时间戳之前的消息
 *          sys:queue:check-monitor-handling --action=delete-before --timestamp=1761996709 --queue=message --save=true
 *      3. 删除指定时间戳之后的消息
 *          sys:queue:check-monitor-handling --action=delete-after --timestamp=1761996709 --queue=message --save=true
 *      4. 检查所有队列进程内存使用情况(内存排序)
 *          sys:queue:check-monitor-handling --action=check-memory --threshold=128
 *      5. 内存使用top排行情况
 *          sys:queue:check-monitor-handling --action=memory-top --top=5
 *      6. CPU负载top排行情况
 *          sys:queue:check-monitor-handling --action=cpu-top --top=5
 *      7. 队列消费速度最慢排名（基于Horizon统计数据）
 *          sys:queue:check-monitor-handling --action=slowest-top --top=5
 *      8. 队列消费完所有消息耗时时间排名
 *          sys:queue:check-monitor-handling --action=longest-top --top=5
 *      9. 队列失败job消息次数排名
 *          sys:queue:check-monitor-handling --action=failed-top --top=5
 *      10. 指定JobID查看详情
 *          sys:queue:check-monitor-handling --action=id-detail --id=ad23d8b4-11c0-471a-8f61-c907315a4f70
 */
// @codingStandardsIgnoreStart
class QueueMonitorHandling extends Command
{
    use ConfirmableTrait;

    protected $signature = 'sys:queue:check-monitor-handling
        {--queue=default : 队列名称}
        {--action= : 动作类型，可选: delete-job |delete-before |delete-after |delete-between |check-memory |memory-top |cpu-top |slowest-top |longest-top | failed-top ｜ id-detail }
        {--job-name= : Job 类名 (delete-job 配合使用)}
        {--timestamp= : 时间戳 (delete-before/delete-after/delete-between 配合使用)}
        {--threshold=128 : 内存阈值(MB), 用于 check-memory }
        {--top=5 : top操作显示前几条数量 （默认：5） }
        {--save=false : 是否执行数据变动的操作（默认：否）}
        {--id= : 指字查询的JobID（默认空）}
        {--pause-horizon=false : 是否在同时暂停Horizon队列（默认：否）}';

    protected $description = '监控或清理 Laravel Redis 队列 / Horizon Worker 的辅助脚本';

    public function handle()
    {
        $queue = "queues:" . $this->option('queue');
        $action = $this->option('action');
        $jobName = $this->option('job-name');
        $timestamp = $this->option('timestamp');
        $threshold = (int)$this->option('threshold');
        $pauseHorizon = filter_var($this->option('pause-horizon'), FILTER_VALIDATE_BOOLEAN);
        $isSave = filter_var($this->option('save'), FILTER_VALIDATE_BOOLEAN);
        $top = (int)$this->option('top');
        $jobId = $this->option('id');

        if (
            !in_array($action, ['delete-job', 'delete-before', 'delete-after', 'delete-between',
                'check-memory', 'memory-top', 'cpu-top', 'slowest-top', 'longest-top', 'failed-top', 'id-detail'])
        ) {
            $this->error("❌ 参数 --action 必须为 delete-job | delete-before | delete-after | delete-between | 
            check-memory | memory-top | cpu-top | slowest-top | longest-top | failed-top");
            return 1;
        }
        //确认 &&  生产环境时会进行确认询问
        if ($isSave && !$this->confirmToProceed()) {
            return 1;
        }

        $startTime = microtime(true);
        $wasPaused = false;

        if ($pauseHorizon) {
            //暂停 Horizon
            $wasPaused = $this->pauseHorizonIfRunning();
        }

        switch ($action) {
            //删除指定Job名称的消息
            case 'delete-job':
                $this->deleteByJobName($queue, $jobName, $isSave);
                break;
            //删除指定时间戳之前的消息
            case 'delete-before':
                $this->deleteByTime($queue, $timestamp, 'before', $isSave);
                break;
            //删除指定时间戳之后的消息
            case 'delete-after':
                $this->deleteByTime($queue, $timestamp, 'after', $isSave);
                break;
            //删除指定时间戳之间的消息
            case 'delete-between':
                $this->deleteByTime($queue, $timestamp, 'between', $isSave);
                break;
            //检查内存使用情况
            case 'check-memory':
                $this->checkWorkerMemory($threshold, $isSave);
                break;
            //内存使用情况
            case 'memory-top':
                //CPU使用情况
            case 'cpu-top':
                $this->memoryAndCpuTop($action, $top);
                break;
            //队列消费速度最慢排名
            case 'slowest-top':
                //队列消费完所有消息耗时时间排名
            case 'longest-top':
                $this->slowAndLongEstimate($action, $top);
                break;
            //队列失败job消息次数排名
            case 'failed-top':
                $this->failedTopQueue($top);
                break;
            //指定JobID详情
            case 'id-detail':
                $this->idDetails($jobId);
                break;
        }

        if ($pauseHorizon && $wasPaused) {
            // 恢复 Horizon
            $this->resumeHorizon();
        }
        $duration = round(microtime(true) - $startTime, 2);
        $this->info("执行完成，耗时 {$duration} 秒。");

        return 0;
    }

    /**
     * 删除指定队列中指定Job 名称的消息
     * @param string $queue
     * @param string|null $jobName
     * @param bool $isSave
     * @return void
     */
    protected function deleteByJobName(string $queue, ?string $jobName, bool $isSave = false)
    {
        if (!$jobName) {
            $this->error("❌ 需要指定 --job-name 参数");
            return;
        }
        $saveTxt = $isSave ? '已经' : '不会真正';
        if ($this->confirm("是否确定删除队列 {$queue} 中所有 Job 名称是 {$jobName} 的消息？")) {
            $this->info("「{$saveTxt}」删除队列 {$queue} 中所有 Job 名称是 {$jobName} 的消息...");
        }

        $batchSize = 1000;  // 每批扫描的数量
        $start = 0;
        $count = 0;
        /** @phpstan-ignore-next-line */
        $total = Redis::llen($queue);

        $this->info("队列 {$queue} 含 {$total} 条消息，开始扫描...");
        while ($start < $total) {
            /** @phpstan-ignore-next-line */
            $items = Redis::lrange($queue, $start, $start + $batchSize - 1);
            if (empty($items)) {
                break;
            }

            // 找出匹配的消息
            $toRemove = [];
            foreach ($items as $item) {
                $decoded = json_decode($item, true);
                if (isset($decoded['displayName']) && $decoded['displayName'] === $jobName) {
                    $toRemove[] = $item;
                }
            }

            if ($isSave) {
                if ($toRemove) {
                    /** @phpstan-ignore-next-line */
                    Redis::pipeline(function ($pipe) use ($queue, $toRemove) {
                        foreach ($toRemove as $item) {
                            $pipe->lrem($queue, 1, $item);
                        }
                    });
                    $count += count($toRemove);
                    $this->info("✅ 已删除 {$count} 条匹配到的消息...");
                }
            }

            $start += $batchSize;
        }


        $this->info("🎯 总共「{$saveTxt}」删除 {$count} 条 Job 名称为 {$jobName} 的消息");
    }

    /**
     * 删除指定队列中指定时间戳的消息
     * @param string $queue
     * @param string|null $timestamp
     * @param string $direction
     * @param bool $isSave
     * @return void
     */
    protected function deleteByTime(string $queue, ?string $timestamp, string $direction, bool $isSave = false)
    {
        if (!$timestamp) {
            $this->error("❌ 需要指定 --timestamp 参数 (UNIX 时间戳)");
            return;
        }
        if (!in_array($direction, ['before', 'after', 'between'])) {
            $this->error("❌ 参数 --action 必须为 delete-before | delete-after | delete-between");
            return;
        }
        $startTimestamp = $endTimestamp = $timestamp;
        if ($direction == 'between') {
            if (strpos($timestamp, ' - ') === false) {
                $this->error("❌ 需要指定 --timestamp 参数 (UNIX 时间戳)，格式为：开始时间戳 - 结束时间戳");
                return;
            }
            list($startTimestamp, $endTimestamp) = explode(' - ', $timestamp);
        } else {
            if (!is_numeric($timestamp)) {
                $this->error("❌ --timestamp 参数 (UNIX 时间戳)类型应为数字");
                return;
            }
            $timestamp = (int)$timestamp;
        }
        $confirmInfo = "";
        if ($direction === 'before') {
            $confirmInfo = " pushedAt < {$timestamp} 的消息...";
        } elseif ($direction === 'after') {
            $confirmInfo = " pushedAt > {$timestamp} 的消息...";
        } elseif ($direction === 'between') {
            $confirmInfo = " pushedAt  >= $startTimestamp && pushedAt <= {$endTimestamp} 之间的消息...";
        }

        $saveTxt = $isSave ? '已经' : '不会真正';
        if ($this->confirm("是否确定删除队列 {$queue} 中时间戳 {$confirmInfo}？")) {
            $this->info("「{$saveTxt}」删除队列 {$queue} 中时间戳" . $confirmInfo);
        }

        $batchSize = 1000; // 每次扫描 1000 条
        $start = 0;
        $count = 0;
        /** @phpstan-ignore-next-line */
        $total = Redis::llen($queue);

        $this->info("📦 队列 {$queue} 共 {$total} 条消息，开始扫描...");

        while ($start < $total) {
            /** @phpstan-ignore-next-line */
            $items = Redis::lrange($queue, $start, $start + $batchSize - 1);
            if (empty($items)) {
                break;
            }

            $toRemove = [];
            foreach ($items as $item) {
                $decoded = json_decode($item, true);
                if (!isset($decoded['pushedAt'])) {
                    continue;
                }
                $match = false;
                $pushedAt = (int)$decoded['pushedAt'];
                if ($direction === 'before') {
                    $match = ($pushedAt < $timestamp);
                } elseif ($direction === 'after') {
                    $match = ($pushedAt > $timestamp);
                } elseif ($direction === 'between') {
                    $match = ($pushedAt >= $startTimestamp && $pushedAt <= $endTimestamp);
                }
                if ($match) {
                    $toRemove[] = $item;
                }
            }

            if ($isSave) {
                if (!empty($toRemove)) {
                    // 使用 pipeline 批量删除，避免多次网络往返
                    /** @phpstan-ignore-next-line */
                    Redis::pipeline(function ($pipe) use ($queue, $toRemove) {
                        foreach ($toRemove as $item) {
                            $pipe->lrem($queue, 1, $item);
                        }
                    });

                    $count += count($toRemove);
                    $this->info("✅ 已删除 {$count} 条匹配{$confirmInfo}");
                }
            }

            $start += $batchSize;
        }

        $this->info("✅ 「{$saveTxt}」总共删除 {$count} 条{$confirmInfo}");
    }

    /**
     * 检查内存使用情况
     * @param int $threshold
     * @param bool $isSave
     * @return void
     */
    protected function checkWorkerMemory(int $threshold, bool $isSave = false)
    {
        // 优先使用 bash，否则用 sh
        $shell = file_exists('/bin/bash') ? 'bash' : 'sh';
        // 改为更详细的 ps 命令
        $cmd = "ps -eo pid,ppid,etime,rss,pmem,pcpu,args --sort=-rss | awk '/artisan (horizon:work|queue:work)/'";

        $process = new \Symfony\Component\Process\Process([$shell, '-c', $cmd]);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error("❌ 无法执行 ps 命令");
            $this->line("错误输出: " . $process->getErrorOutput());
            $this->line("标准输出: " . $process->getOutput());
            return;
        }

        $output = trim($process->getOutput());
        if (empty($output)) {
            $this->warn("⚠️ 未检测到 'artisan horizon:work' 或 'artisan queue:work' 进程");
            return;
        }

        $this->info("✅ 当前 Worker 进程列表（按内存使用降序排列）「内存阈值({$threshold}MB)」:");
        $this->line(str_repeat('-', 80));

        $lines = array_filter(explode("\n", trim($output)));
        $overLimit = [];
        $normalWorkers = [];

        foreach ($lines as $line) {
            // ✅ 正则安全匹配
            if (preg_match('#artisan (horizon:work|queue:work)#i', $line)) {
                // 分割 ps 输出列，提取 rss 列（第 4 列，单位 KB）
                $parts = preg_split('/\s+/', trim($line));
                if (count($parts) < 7) {
                    continue;
                }

                $pid = $parts[0] ?? 'N/A';
                $rssKB = (int)($parts[3] ?? 0);
                $memMB = round($rssKB / 1024, 2);
                $etime = $parts[2] ?? '';
                $pcpu = $parts[5] ?? '';
                if (count($parts) > 20) {
                    $worker = ($parts[8] ?? '') . " " . ($parts[9] ?? '');
                    $queue = $parts[16] ?? '';
                    if (!$queue) {
                        $worker = ($parts[8] ?? '') . " " . ($parts[9] ?? '');
                        $queue = $parts[10] ?? '';
                    }
                } else {
                    $worker = ($parts[10] ?? '') . " " . ($parts[11] ?? '');
                    $queue = $parts[18] ?? '';
                    if (!$queue) {
                        $worker = ($parts[10] ?? '') . " " . ($parts[11] ?? '');
                        $queue = $parts[12] ?? '';
                    }
                }
                $cmd = implode(' ', array_slice($parts, 7));
                $workerInfo = [
                    'pid' => $pid,
                    'worker' => str_limit($worker, 80, '...'),
                    'queue' => str_limit($queue, 50, '...'),
                    'cpu' => $pcpu . '%',
                    'mem' => $memMB . 'MB',
                    'cmd' => str_limit($cmd, 500, '...'),
                ];
                if ($memMB > $threshold) {
                    $this->line("   运行时长：{$etime}，命令：{$cmd}");
                    $overLimit[] = $workerInfo;
                } else {
                    $normalWorkers[] = $workerInfo;
                }
            }
        }
        $normalCount = count($normalWorkers);
        if (!empty($overLimit)) {
            $count = count($overLimit);
            $this->error("⚠️ 以下 Worker 有{$count}个进程存在有内存超限（阈值：{$threshold} MB）");
            $overLimitTable = [];
            foreach ($overLimit as $k => $overInfo) {
                $overLimitTable[] = [
                    'Key' => $k + 1,
                    'Pid' => $overInfo['pid'],
                    'Worker' => $overInfo['worker'],
                    'Queue' => $overInfo['queue'],
                    'CPU' => $overInfo['cpu'],
                    'MEM' => $overInfo['mem'],
                    'CMD' => $overInfo['cmd'],
                ];
            }
            $this->table(['Key', 'Pid', 'Worker', 'Queue', 'CPU', 'MEM', 'CMD'], $overLimitTable, 'box-double');
            if (!empty($normalWorkers)) {
                $this->info("✅ 以下 Worker 有{$normalCount}个进程正常（阈值：{$threshold} MB）");
            }
        } else {
            $this->info("✅ 所有 Worker {$normalCount}个进程正常（阈值：{$threshold} MB）");
        }
        $normalWorkersTable = [];
        foreach ($normalWorkers as $k => $val) {
            $normalWorkersTable [] = [
                'Key' => $k + 1,
                'Pid' => $val['pid'],
                'Worker' => $val['worker'],
                'Queue' => $val['queue'],
                'CPU' => $val['cpu'],
                'MEM' => $val['mem'],
                'CMD' => $val['cmd'],
            ];
        }
        $this->table(['Key', 'Pid', 'Worker', 'Queue', 'CPU', 'MEM', 'CMD'], $normalWorkersTable);
    }

    /**
     * 获取内存和CPU使用率
     * @param string $direction
     * @param int $top 显示前几条数据
     * @return void
     */
    protected function memoryAndCpuTop(string $direction, int $top = 5)
    {
        // 优先使用 bash，否则用 sh
        $shell = file_exists('/bin/bash') ? 'bash' : 'sh';
        // 改为更详细的 ps 命令
        $cmd = "";
        $cmeStartText = "";
        if ($direction == 'memory-top') {
            // 按内存使用降序排列
            $cmd = "ps -eo pid,ppid,etime,rss,pmem,pcpu,args --sort=-rss | awk '/artisan (horizon:work|queue:work)/'";
            $cmeStartText = "✅ 当前 Worker 进程列表（按内存使用降序排列）「前{$top}条」:";
        } elseif ($direction == 'cpu-top') {
            // 按 CPU 使用降序排列
            $cmd = "ps -eo pid,ppid,etime,rss,pmem,pcpu,args --sort=-pcpu | awk '/artisan (horizon:work|queue:work)/'";
            $cmeStartText = "✅ 当前 Worker 进程列表（按CPU使用降序排列）「前{$top}条」:";
        }
        if ($top > 0) {
            $cmd .= " | head -n {$top}";
        }

        $process = new \Symfony\Component\Process\Process([$shell, '-c', $cmd]);
        $process->run();

        if (!$process->isSuccessful()) {
            $this->error("❌ 无法执行 ps 命令");
            $this->line("错误输出: " . $process->getErrorOutput());
            $this->line("标准输出: " . $process->getOutput());
            return;
        }
        $output = trim($process->getOutput());
        if (empty($output)) {
            $this->warn("⚠️ 未检测到 'artisan horizon:work' 或 'artisan queue:work' 进程");
            return;
        }

        $this->info($cmeStartText);
        $this->line(str_repeat('-', 80));

        $lines = array_filter(explode("\n", trim($output)));
        $stats = [];

        $key = 0;
        foreach ($lines as $line) {
            // ✅ 正则安全匹配
            if (preg_match('#artisan (horizon:work|queue:work)#i', $line)) {
                // 分割 ps 输出列，提取 rss 列（第 4 列，单位 KB）
                $parts = preg_split('/\s+/', trim($line));
                if (count($parts) < 7) {
                    continue;
                }
                $pid = $parts[0] ?? 'N/A';
                $rssKB = (int)($parts[3] ?? 0);
                $memMB = round($rssKB / 1024, 2);
                $pcpu = $parts[5] ?? '';
                if (count($parts) > 20) {
                    $worker = ($parts[8] ?? '') . " " . ($parts[9] ?? '');
                    $queue = $parts[16] ?? '';
                    if (!$queue) {
                        $worker = ($parts[8] ?? '') . " " . ($parts[9] ?? '');
                        $queue = $parts[10] ?? '';
                    }
                } else {
                    $worker = ($parts[10] ?? '') . " " . ($parts[11] ?? '');
                    $queue = $parts[18] ?? '';
                    if (!$queue) {
                        $worker = ($parts[10] ?? '') . " " . ($parts[11] ?? '');
                        $queue = $parts[12] ?? '';
                    }
                }
                $key += 1;
                $stats[] = [
                    'key' => $key,
                    'pid' => $pid,
                    'worker' => str_limit($worker, 80, '...'),
                    'queue' => str_limit($queue, 50, '...'),
                    'cpu' => $pcpu . '%',
                    'mem' => $memMB . 'MB'
                ];
            }
        }
        if ($direction == 'memory-top') {
            $this->table(['Key', 'Pid', 'Worker', 'Queue', 'CPU', 'MEM'], $stats);
        } elseif ($direction == 'cpu-top') {
            $this->table(['Key', 'Pid', 'Worker', 'Queue', 'CPU', 'MEN'], $stats);
        }
    }


    /**
     * 获取队列处理速度和运行时间
     * @param string $direction
     * @param int $top 显示前几条数据
     * @return void
     */
    protected function slowAndLongEstimate(string $direction, int $top = 5)
    {
        // 1. 读取被 Horizon 统计的队列集合
        $measuredKey = 'horizon:measured_queues';
        /** @phpstan-ignore-next-line */
        $queues = Redis::smembers($measuredKey) ?: [];

        if (empty($queues)) {
            $this->error("未找到任何被 Horizon 统计的队列（Redis key: {$measuredKey} 为空）。");
            return;
        }
        $slowestStats = collect();
        $longestStats = collect();

        foreach ($queues as $queue) {
            // metrics key
            $metricsKey = "{$queue}";
            /** @phpstan-ignore-next-line */
            $metrics = Redis::hgetall($metricsKey) ?? [];

            // throughput：每分钟消费 job 数量
            $throughput = isset($metrics['throughput']) ? (float)$metrics['throughput'] : 0.0;
            // runtime：平均每个 job 运行时间（ms）
            $runtime = isset($metrics['runtime']) ? (float)$metrics['runtime'] : null;
            if (!$runtime && $throughput <= 0) {
                continue;
            }

            //  如果仍含有冒号，取最后一部分
            $endQueue = $queue;
            if (strpos($queue, ':') !== false) {
                $parts = explode(':', $queue);
                $endQueue = end($parts);
            }

            // 队列长度（queues:{queue}）
            $listQueueKey = "queues:{$endQueue}";
            try {
                /** @phpstan-ignore-next-line */
                $length = (int)Redis::llen($listQueueKey);
            } catch (\Exception $e) {
                // 防护：若 Redis 没有对应list，设置为0
                $length = 0;
            }

            $etaMs = $runtime ? round($runtime * $length, 2) : 0;

            $stats = [
                'queue' => $listQueueKey,
                'throughput_per_min' => $throughput,
                'length' => $length,
                'avg_runtime_ms' => round($runtime, 2),
                'eta_ms' => $etaMs,
            ];
            $slowestStats->push($stats);
            if ($etaMs > 0) {
                $longestStats->push($stats);
            }
        }

        // 排序并取前5
        $slowest = $slowestStats->sortBy('throughput_per_min')->values()->take($top);
        $longest = $longestStats->sortBy('eta_sort')->values()->take($top);

        if ($direction == 'slowest-top') {
            $this->info("🐢 消费速度最慢前 {$top} 个队列（通过 每分钟消费 job 数量 计算排序）:");
            $this->table(
                ['Queue', 'Throughput/min', 'Length', 'AvgRuntime(ms)', 'ETA(ms)'],
                $slowest->map(function ($i) {
                    return [
                        $i['queue'],
                        $i['throughput_per_min'],
                        $i['length'],
                        $i['avg_runtime_ms'] ?? '-',
                        $i['eta_ms'],
                    ];
                })->toArray()
            );
        } elseif ($direction == 'longest-top') {
            if ($longest->isEmpty()) {
                $this->warn("⚠️ 当前队列没有等待消费的消息，无法预计清空时间");
                return;
            }
            $count = $longest->count();
            $this->info("\n⏳ 预计清空时间最长前 {$count} 个队列:（通过平均每个 job 运行时间 * 队列长度 计算排序）");
            $this->table(
                ['Queue', 'Throughput/min', 'Length', 'AvgRuntime(ms)', 'ETA(ms)'],
                $longest->map(function ($i) {
                    return [
                        $i['queue'],
                        $i['throughput_per_min'],
                        $i['length'],
                        $i['avg_runtime_ms'] ?? '-',
                        $i['eta_ms'],
                    ];
                })->toArray()
            );
        }
        return;
    }

    /**
     * 获取最近失败的队列
     * @param int $top
     * @return void
     */
    protected function failedTopQueue(int $top = 5)
    {
        $key = 'horizon:recent_failed_jobs';

        // 检查 Redis 键是否存在
        /** @phpstan-ignore-next-line */
        if (!Redis::exists($key)) {
            $this->warn("⚠️ Redis 键 {$key} 不存在，最近没有失败的任务。");
            return;
        }

        $batchSize = 1000;
        $failedJobs = [];
        $queueCount = [];
        $cursor = '0';
        $scanned = 0;
        $processed = 0;

        $this->info("📦 开始分批扫描 {$key}（每次最多 {$batchSize} 条）...");

        do {
            // 使用 ZSCAN 逐批遍历
            /** @phpstan-ignore-next-line */
            [$nextCursor, $members] = Redis::zscan($key, $cursor, 'COUNT', $batchSize);
            $cursor = $nextCursor;

            if (empty($members)) {
                continue;
            }

            $jobIds = array_keys($members);
            $scanned += count($jobIds);

            /** @phpstan-ignore-next-line */
            $pipeline = Redis::pipeline();
            foreach ($jobIds as $jobId) {
                $pipeline->hgetall("horizon:" . (string)$jobId);
            }
            $results = $pipeline->execute();

            foreach ($results as $hash) {
                if (!is_array($hash) || empty($hash['name'])) {
                    continue; // 数据异常
                }

                $queueName = $hash['name'];
                $queueCount[$queueName] = ($queueCount[$queueName] ?? 0) + 1;
                if (isset($failedJobs[$queueName])) {
                    $failedJobs[$queueName]['failed_count'] = $queueCount[$queueName];
                    if (isset($hash['failed_at']) && $hash['failed_at'] > $failedJobs[$queueName]['failed_at']) {
                        $failedJobs[$queueName]['failed_at'] = $hash['failed_at'];
                        $failedJobs[$queueName]['id'] = $hash['id'] ?? '';
                        $failedJobs[$queueName]['exception'] = $hash['exception'] ?? '';
                    }
                } else {
                    $failedJobs[$queueName] = [
                        'failed_count' => $queueCount[$queueName],
                        'name' => $queueName,
                        'queue' => $hash['queue'] ?? '',
                        'id' => $hash['id'] ?? '',
                        'exception' => $hash['exception'] ?? '',
                        'failed_at' => $hash['failed_at'] ?? 0,
                    ];
                }
                $processed++;
            }

            // 进度提示
            $this->line("已扫描 {$scanned} 条，解析成功 {$processed} 条...");
        } while ($cursor !== '0');

        if (empty($queueCount)) {
            $this->warn('⚠️ 未检测有失败队列消息记录');
            return;
        }

        arsort($queueCount);
        $topQueues = array_slice($queueCount, 0, $top, true);

        // 输出结果
        $this->info("最近失败任务中，错误次数最多的前 {$top} 个队列：\n");

        $headers = ['排名', '队列名', '失败次数', '失败时间（最后一次）', '失败ID（最后一次）', '失败原因（最后一次）'];
        $rows = [];
        $rank = 1;
        foreach ($topQueues as $queue => $count) {
            $failedAt = '';
            $failedID = '';
            $exception = '';
            if (isset($failedJobs[$queue])) {
                $failedAt = date('Y-m-d H:i:s', (int)$failedJobs[$queue]['failed_at']);
                $failedID = $failedJobs[$queue]['id'];
                $exception = $failedJobs[$queue]['exception'];
            }
            $rows[] = [$rank++, $queue, $count, $failedAt, $failedID, str_limit($exception, 50, '...')];
        }

        $this->table($headers, $rows);
        return;
    }


    /**
     * 获取任务详情
     * @param string $id
     * @return void
     */
    protected function idDetails(string $id)
    {
        if (!$id) {
            $this->error("❌ 需要指定 --id 参数");
            return;
        }
        $key = "horizon:{$id}";
        /** @phpstan-ignore-next-line */
        if (!Redis::exists($key)) {
            $this->error("❌ 未找到 key: {$key}");
            return;
        }
        /** @phpstan-ignore-next-line */
        $data = Redis::hgetall($key);
        if (empty($data)) {
            $this->warn("⚠️ key 存在，但没有字段。");
            return;
        }

        $this->line("\n📋 <fg=yellow>Redis Key:</> <fg=green>{$key}</>");
        $this->line(str_repeat('═', 110));

        // 字段中文说明
        $fieldDescriptions = [
            'id' => '任务唯一标识',
            'name' => 'Job 类名（任务名称）',
            'queue' => '所属队列名称',
            'status' => '当前状态（pending / completed / failed 等）',
            'reserved_at' => '被 Worker 取出处理的时间',
            'completed_at' => '任务完成时间',
            'failed_at' => '任务失败时间',
            'updated_at' => '状态更新时间',
            'connection' => '队列连接名（如 redis）',
            'context' => '任务上下文信息（通常为空）',
            'exception' => '任务抛出的异常堆栈',
            'payload' => '完整任务负载（包含 Job 数据、参数）',
        ];

        // 优先字段顺序
        $priorityOrder = [
            'id', 'name', 'queue', 'status',
            'reserved_at', 'completed_at', 'failed_at', 'updated_at',
            'connection', 'context', 'exception', 'payload'
        ];

        $ordered = [];
        foreach ($priorityOrder as $k) {
            if (isset($data[$k])) {
                $ordered[$k] = $data[$k];
                unset($data[$k]);
            }
        }
        $data = array_merge($ordered, $data);

        $maxKeyLength = max(array_map('strlen', array_keys($data)));

        foreach ($data as $field => $value) {
            $desc = $fieldDescriptions[$field] ?? '';
            $fieldLabel = str_pad($field, $maxKeyLength, ' ');
            $separator = str_repeat('─', 110);

            // 时间字段格式化
            if (preg_match('/_at$/', $field) && is_numeric($value)) {
                $formatted = date('Y-m-d H:i:s', (int)$value);
                $this->line("<fg=blue>{$fieldLabel}</>: <fg=green>{$formatted}</>  (<fg=gray>{$value}</>)    <fg=yellow>// {$desc}</>");
                $this->line($separator);
                continue;
            }

            // JSON 字段格式化
            if ($this->isJson($value)) {
                $decoded = json_decode($value, true);
                $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                $this->line("<fg=blue>{$fieldLabel}</>:    <fg=yellow>// {$desc}</>");
                $this->line("<fg=white>{$pretty}</>");
                $this->line($separator);
                continue;
            }

            // 多行（异常堆栈）
            if (strpos($value, "\n") !== false) {
                $this->line("<fg=blue>{$fieldLabel}</>:    <fg=yellow>// {$desc}</>");
                $lines = explode("\n", trim($value));
                foreach ($lines as $line) {
                    $this->line("  <fg=white>{$line}</>");
                }
                $this->line($separator);
                continue;
            }

            // 普通字段
            $this->line("<fg=blue>{$fieldLabel}</>: <fg=white>{$value}</>    <fg=yellow>// {$desc}</>");
            $this->line($separator);
        }
    }

    protected function isJson($string)
    {
        if (!is_string($string)) {
            return false;
        }

        json_decode($string);
        return json_last_error() === JSON_ERROR_NONE;
    }


    /**
     * 暂停 Horizon（如果正在运行）
     */
    protected function pauseHorizonIfRunning(): bool
    {
        $status = Artisan::call('horizon:status');
        $output = trim(Artisan::output());

        if (str_contains($output, 'running')) {
            $this->info("⏸ 检测到 Horizon 正在运行，准备暂停...");
            Artisan::call('horizon:pause');
            $this->info("✅ Horizon 已暂停消费。");
            return true;
        }

        $this->info("ℹ️ Horizon 当前未运行，无需暂停。");
        return false;
    }

    /**
     * 恢复 Horizon 消费
     */
    protected function resumeHorizon()
    {
        $this->info("▶️ 正在恢复 Horizon 消费...");
        Artisan::call('horizon:continue');
        $this->info("✅ Horizon 已恢复正常工作。");
    }
    // @codingStandardsIgnoreEnd
}
