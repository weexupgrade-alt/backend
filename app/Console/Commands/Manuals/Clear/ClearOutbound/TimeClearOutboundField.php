<?php

namespace App\Console\Commands\Manuals\Clear\ClearOutbound;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class TimeClearOutboundField extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:clear:clear-outbound:time-clear-outbound-field {see?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '自动清理出库单字段，跳过每日扣费的敏感时间，其余时间清理出库单表字段';

    /**
     * 需要清理的字段列表
     */
    private const clear_fields = [
        'type_backup',
        'shopify_order_id',
        'cn22_form_url',
        'is_mws',
        'shipment_id'
    ];

    /**
     * Redis缓存键名
     */
    private const redis_key = 'time_clear_outbound_field_last_processed';

    /**
     * 每次处理的记录数量
     */
    private const batch_size = 5;

    public function handle()
    {
        $maxRetries = 3;
        $retryCount = 0;

        // 增加一个错误重试机制。
        while ($retryCount <= $maxRetries) {
            try {
                return $this->doHandle();
            } catch (\Throwable $e) {
                if (str_contains($e->getMessage(), 'Allowed memory size')) {
                    $retryCount++;
                    $this->error("内存溢出错误，第 {$retryCount} 次重试 (最多 {$maxRetries} 次)");
                    Helper::writeLog('clear-outbound-field', "内存溢出错误，第 {$retryCount} 次重试: " . $e->getMessage());

                    if ($retryCount <= $maxRetries) {
                        // 清理内存并等待
                        gc_collect_cycles();
                        sleep(5); // 等待5秒后重试
                        continue;
                    }
                }
                // 如果不是内存错误或重试次数已用完，抛出异常
                throw $e;
            }
        }

        $this->error("脚本因内存溢出错误重试次数已用完，执行失败");
        Helper::writeLog('clear-outbound-field', '脚本因内存溢出错误重试次数已用完，执行失败');
        return 1;
    }

    public function doHandle()
    {
        // 检查是否有 see 参数，如果有的话，查看当前运行状态。
        if ($this->argument('see')) {
            $this->showCachedData();
            return 0;
        }

        $this->info('开始执行出库单字段清理任务...');
        Helper::writeLog('clear-outbound-field', '开始执行出库单字段清理任务');

        while (true) {
            // 检查是否在扣费时间段内（16:40-20:00）
            $this->checkAndSleepDuringPeakHours();

            // 获取上次处理的位置信息
            $lastProcessedData = $this->getLastProcessedData();
            $lastId = $lastProcessedData['id'] ?? 0;

            // 获取待处理的记录
            $records = $this->fetchNextBatchRecords($lastId);

            // 如果没有更多记录，说明已经处理完所有数据
            if ($records->isEmpty()) {
                $this->info('所有记录已处理完毕，脚本结束。');
                Helper::writeLog('clear-outbound-field', '所有记录已处理完毕，脚本结束');
                break;
            }

            /** @var OutboundOrder $record */
            foreach ($records as $record) {
                // 再次检查是否在扣费时间段内
                $this->checkAndSleepDuringPeakHours();
                // 处理单条记录
                $result = $this->processRecord($record);
                // 保存处理位置到Redis
                $this->saveLastProcessedData($record, $result);
                // 释放内存
                unset($record);
                // 休眠0.10秒 减轻cpu压力
                usleep(100000); // 休眠0.1秒，减轻CPU压力
            }
            // 在批次处理完成后释放内存
            unset($records);
            gc_collect_cycles(); // 强制垃圾回收
        }

        $this->info('出库单字段清理任务执行完成。');
        Helper::writeLog('clear-outbound-field', '出库单字段清理任务执行完成');
        return 0;
    }

    /**
     * 显示缓存中的数据
     */
    private function showCachedData(): void
    {
        $data = $this->getLastProcessedData();
        if (empty($data)) {
            $this->info('暂无缓存数据');
            return;
        }

        $this->info('当前缓存数据:');
        $this->info('ID: ' . ($data['id'] ?? 'N/A'));
        $this->info('创建时间: ' . ($data['created_at'] ?? 'N/A'));
        $this->info('处理时间: ' . ($data['processed_at'] ?? 'N/A'));
        $this->info('已备份记录数: ' . ($data['backup_count'] ?? 0));
    }

    /**
     * 获取上次处理的位置信息
     */
    private function getLastProcessedData(): array
    {
        $data = Redis::get(self::redis_key);
        return $data ? json_decode($data, true) : [];
    }

    /**
     * 保存最后处理的位置信息到Redis
     *
     * @param OutboundOrder $record 处理的记录
     * @param bool $result
     * @return void
     */
    private function saveLastProcessedData(OutboundOrder $record, $result): void
    {
        $data = [
            'id' => $record->id,
            'created_at' => $record->created_at->format('Y-m-d H:i:s'),
            'processed_at' => now()->format('Y-m-d H:i:s'),
            // 如果成功备份，则增加备份计数，否则保持原样
            'backup_count' => !$result ? $this->getBackupCount() : $this->getBackupCount() + 1  // 增加备份计数
        ];

        Redis::set(self::redis_key, json_encode($data));
    }

    /**
     * 获取备份计数
     */
    private function getBackupCount(): int
    {
        $data = $this->getLastProcessedData();
        return isset($data['backup_count']) ? (int)$data['backup_count'] : 0;
    }

    /**
     * 获取下一批需要处理的记录
     *
     * @param int $lastId 上次处理的ID
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function fetchNextBatchRecords(int $lastId): \Illuminate\Database\Eloquent\Collection
    {
        // 查询软删除的订单
        $query = OutboundOrder::withTrashed()->select(['id', 'created_at', 'meta', 'type_backup', 'shopify_order_id', 'cn22_form_url', 'is_mws', 'shipment_id']);

        if ($lastId > 0) {
            $query->where('id', '>', $lastId);
        }

        return $query->where('created_at', '<=', '2025-11-04 23:59:59')
                     ->orderBy('id', 'asc')
                     ->limit(self::batch_size)
                     ->get();
    }

    /**
     * 处理单条记录
     *
     * @param OutboundOrder $record 记录
     */
    private function processRecord(OutboundOrder $record): bool
    {
        try {
            $id = $record->id;

            // 先释放原始记录的内存
            unset($record);
            // 使用悲观锁锁定记录，防止并发修改
            $record = OutboundOrder::withTrashed()
                ->select(['id', 'meta', 'type_backup', 'shopify_order_id', 'cn22_form_url', 'is_mws', 'shipment_id'])
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                $msg = "记录 ID:{$id} 不存在";
                $this->error($msg);
                Helper::writeLog('clear-outbound-field', $msg);
                return false;
            }

            $meta = $record->meta ?? [];
            if (!is_array($meta)) {
                $meta = [];
            }

            $isBackup = false;
            // 备份数据 - 只备份有效值
            foreach (self::clear_fields as $field) {
                $originalValue = $record->getOriginal($field);

                // 对于特定字段，只在值不为 null 时进行备份
                if (in_array($field, ['type_backup', 'shopify_order_id', 'cn22_form_url', 'shipment_id'])) {
                    if ($originalValue !== null) {
                        $meta[$field] = $originalValue;
                        $isBackup = true;
                    }
                } elseif ($field === 'is_mws') {
                    // 对于 is_mws 字段，只在值不为 false 时进行备份
                    if ($originalValue !== false) {
                        $meta[$field] = $originalValue;
                        $isBackup = true;
                    }
                }
            }

            // 更新meta字段
            if ($isBackup) {
                $record->meta = $meta;
                $record->save();

                $msg = "成功处理记录 ID:{$record->id}，字段值为：type_backup：{$record->type_backup}，shopify_order_id：{$record->shopify_order_id}，cn22_from_url：{$record->cn22_form_url}，shipment_id：{$record->shipment_id}，is_mws：{$record->is_mws}";
                $msg .= PHP_EOL . '当前以备份：' . ($this->getBackupCount() + 1) . ' 条数据';
            } else {
                $msg = "记录 ID:{$record->id} 无需处理";
            }
            // 立即释放记录对象
            unset($freshRecord);

            $this->info($msg);
            if ($isBackup) {
                Helper::writeLog('clear-outbound-field', $msg);
            }
            return $isBackup;
        } catch (\Exception $e) {
            $msg = "处理记录 ID:{$record->id} 时发生错误: " . $e->getMessage();
            $this->error($msg);
            Helper::writeLog('clear-outbound-field', $msg);
            return false;
        }
    }

    /**
     * 检查是否在扣费高峰期并休眠
     * @return void
     */
    private function checkAndSleepDuringPeakHours(): void
    {
        $currentHour = (int) date('H');
        $currentMinute = (int) date('i');

        // 检查是否在16:40-20:00之间
        $isPeakTime = ($currentHour == 16 && $currentMinute >= 40) ||
                      ($currentHour > 16 && $currentHour < 20) ||
                      ($currentHour == 20 && $currentMinute == 0);

        // 如果在扣费时间段内，则休眠直到20:00
        if ($isPeakTime) {
            $this->info('检测到当前处于扣费高峰期(16:40-20:00)，脚本将暂停执行...');
            Helper::writeLog('clear-outbound-field', '检测到当前处于扣费高峰期(16:40-20:00)，脚本将暂停执行');

            // 计算距离20:00的秒数
            $now = time();
            $eightPM = strtotime('today 20:00');
            $sleepSeconds = $eightPM - $now;

            if ($sleepSeconds > 0) {
                $msg = "脚本将休眠 {$sleepSeconds} 秒，直到 20:00";
                $this->info($msg);
                Helper::writeLog('clear-outbound-field', $msg);
                sleep($sleepSeconds);
            }
        }
    }
}
// @codingStandardsIgnoreEnd
