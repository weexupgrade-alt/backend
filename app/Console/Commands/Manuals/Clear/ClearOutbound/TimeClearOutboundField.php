<?php

namespace App\Console\Commands\Manuals\Clear\ClearOutbound;

use App\Exceptions\LogicException;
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
    protected $signature = 'manuals:clear:clear-outbound:time-clear-outbound-field {fileIndex?} {see?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '从指定文件读取ID列表，自动备份出库单字段';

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
    private $batchSize = 100;

    public function handle()
    {
        // 检查是否有 see 参数，如果有的话，查看当前运行状态。
        if ($this->argument('see')) {
            $this->showCachedData();
            return 0;
        }

        // 获取文件序号参数
        $fileIndex = $this->argument('fileIndex');
        if ($fileIndex === null) {
            $this->error('请提供文件序号参数');
            return 1;
        }

        if (!is_numeric($fileIndex) || $fileIndex < 0) {
            $this->error('文件序号必须是非负整数');
            return 1;
        }

        $filePath = storage_path("temp/backupOutboundField/split/zipto_public_outbound_orders_part_{$fileIndex}.csv");
        if (!file_exists($filePath)) {
            $this->error("文件不存在: {$filePath}");
            return 1;
        }

        $this->info("开始处理文件: {$filePath}");
        Helper::writeLog('clear-outbound-field', "开始处理文件: {$filePath}");

        // 读取文件内容并排序
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->info("文件包含 " . count($lines) . " 行数据");
        Helper::writeLog('clear-outbound-field', "文件包含 " . count($lines) . " 行数据");

        // 将字符串ID转换为整数并排序
        $ids = array_map('intval', $lines);
        sort($ids, SORT_NUMERIC);

        $this->info("数据已排序，开始处理...");

        // 获取上次处理的位置信息
        $lastProcessedData = $this->getLastProcessedData();
        $lastProcessedId = $lastProcessedData['id'] ?? 0;

        $this->info("上次处理到ID: {$lastProcessedId}");
        // 过滤掉已处理的ID
        $idsToProcess = array_filter($ids, function($id) use ($lastProcessedId) {
            return $id > $lastProcessedId;
        });
        $skippedCount = count($ids) - count($idsToProcess);
        if ($skippedCount > 0) {
            $this->info("跳过 {$skippedCount} 个已处理的ID");
            Helper::writeLog('clear-outbound-field', "跳过 {$skippedCount} 个已处理的ID");
        }

        $this->info("需要处理 " . count($idsToProcess) . " 个ID");
        Helper::writeLog('clear-outbound-field', "需要处理 " . count($idsToProcess) . " 个ID");

        $chunks = array_chunk($idsToProcess, $this->batchSize);

        foreach ($chunks as $chunk) {
            $records = OutboundOrder::withTrashed()
                ->select(['id', 'created_at', 'meta', 'type_backup', 'shopify_order_id', 'cn22_form_url', 'is_mws', 'shipment_id'])
                ->whereIn('id', $chunk)
                ->get()
                ->keyBy('id'); // 按ID建立索引，便于快速查找

            // 按原始顺序处理每个ID
            foreach ($chunk as $id) {
                if ($records->has($id)) {
                    $record = $records->get($id);
                    $result = $this->processRecord($record);
                    $this->saveLastProcessedData($record, $result);
                    unset($record); // 释放内存
                } else {
                    throw new LogicException("记录 ID:{$id} 不存在，请进行检查");
                }

                // 休眠0.05秒减轻CPU压力
                usleep(50000); // 休眠0.05秒
            }

            // 处理完一个批次后释放内存
            unset($records);
            gc_collect_cycles();
        }

        $this->info("文件: {$filePath} 处理完成");
        Helper::writeLog('clear-outbound-field', "文件: {$filePath} 处理完成");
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
     * 处理单条记录
     *
     * @param OutboundOrder $record 记录
     */
    private function processRecord(OutboundOrder $record): bool
    {
        try {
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
                $msg .= PHP_EOL . '当前已备份：' . ($this->getBackupCount() + 1) . ' 条数据';
            } else {
                $msg = "记录 ID:{$record->id} 无需处理";
            }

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
}
// @codingStandardsIgnoreEnd
