<?php

namespace App\Console\Commands\Ones\Release\Storage;

use App\Helper;
use App\WarehouseStorage;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class SetWarehouseStorageLayer extends Command
{
    protected $signature = 'one:release:storage:set-warehouse-storage-layer {--type=check,remaining,save}';

    protected $description = '处理对应仓库储位楼层分布情况';

    private int $warehouseId = 1;

//    private array $layers = [
//        1 => [
//            'rack' => ['1-10500'],
//            'stack' => ['1-4000']
//        ],
//        2 => [
//            'rack' => ['20001-30000'],
//            'stack' => ['20001-30000']
//        ],
//        3 => [
//            'stack' => ['30001+']
//        ],
//        4 => [
//            'stack' => ['4001-20000']
//        ]
//    ];
    private array $layers = [
        2 => [
            'rack' => ['1-10500'],
            'stack' => ['1-4277']
        ],
        3 => [
            'rack' => ['20001-30000'],
            'stack' => ['20001-29500']
        ],
        4 => [
            'stack' => ['30001-31415']
        ]
    ];

    public function handle()
    {
        $type = $this->option('type') ?? 'info';
        $result = $this->check();

        if (!$result || $type === 'check') {
            return Command::SUCCESS;
        }

        match ($type) {
            'remaining' => $this->remaining(),
            'save' => $this->save(),
            default => null
        };

        $this->info('脚本执行结束');
        return Command::SUCCESS;
    }

    public function save(): void
    {
        $this->remaining(true);
    }

    /**
     * 查看在当前仓库下，还没有被设置的储位楼层有哪些
     */
    public function remaining(bool $save = false): void
    {
        $this->info('开始检测本次配置储位楼层覆盖情况');

        $uncoveredStorages = [];

        // 加一个进度条
        $query = WarehouseStorage::query()
                ->where('warehouse_id', $this->warehouseId);

        $bar = $this->output->createProgressBar(
            $query->count()
        );

        // 只出库的储位不纳入统计
        // ->where('allow_type', '!=', WarehouseStorage::ALLOW_TYPE_OUTBOUND)
        $query->chunkById(1500, function ($storages) use (&$uncoveredStorages, $save, &$bar) {
            foreach ($storages as $storage) {
                $bar->advance();
                $containerId = $storage->container_id;
                $areaType = $storage->storage_area;

                $found = false;

                foreach ($this->layers as $layerId => $layer) {
                    if (isset($layer[$areaType])) {
                        foreach ($layer[$areaType] as $range) {
                            $parsedRange = $this->parseRanges([$range]);

                            foreach ($parsedRange as $r) {
                                if ($this->isInRange($containerId, $r)) {
                                    $found = true;
                                    if ($save) {
                                        $storage->layer = $layerId;
                                        if ($storage->isDirty()) {
                                            $storage->save();
                                            // 保存完毕 记录日志
                                            Helper::writeLog(
                                                'temp',
                                                "setWarehouseStorageLayer " . $storage->id . "：set layer: {$storage->layer_id}"
                                            );
                                        }
                                    }
                                    continue 2;
                                }
                            }
                        }
                    }
                }

                if (!$found) {
                    $uncoveredStorages[] = "{$storage->storage_area} - {$storage->container_id} - {$storage->allow_type}";
                }
            }
        });

        $bar->finish();
        echo PHP_EOL;

        if (!empty($uncoveredStorages)) {
            $this->warn('以下储位未被配置覆盖:');
            $csv = "仓库ID,储位区域,储位编号,储位类型（all：可进可出，outbound：只出不进）" . PHP_EOL;
            foreach ($uncoveredStorages as $id) {
                [$area, $container, $allowType] = explode(' - ', $id);
                $csv .= "{$this->warehouseId},{$area},{$container},{$allowType}" . PHP_EOL;
                $this->line("{$area} - {$container} - {$allowType}");
            }
            file_put_contents(storage_path('warehouse_storage_layer_conflicts.csv'), $csv);
        } else {
            $this->info('所有储位均已被配置覆盖');
        }
    }

    /**
     * 判断指定值是否在给定的范围中
     */
    private function isInRange(int $value, array $range): bool
    {
        return $range['max'] === null ?
            $value >= $range['min'] :
            $value >= $range['min'] && $value <= $range['max'];
    }

    public function check(): bool
    {
        $conflicts = [];

        $allParsedLayers = [];
        foreach ($this->layers as $layerId => $layer) {
            $parsedAreas = [];
            foreach ($layer as $areaType => $ranges) {
                $parsedAreas[$areaType] = $this->parseRanges($ranges);
            }
            $allParsedLayers[$layerId] = $parsedAreas;

            $this->checkSameLayerConflicts($conflicts, $parsedAreas, $layerId);
        }

        $this->checkCrossLayerConflicts($conflicts, $allParsedLayers);

        if (!empty($conflicts)) {
            $this->outputConflicts($conflicts);
            return false;
        }

        $this->info('储位配置冲突检测通过');
        return true;
    }

    /**
     * 解析储位范围数组（支持'1-4000'和'30001+'格式）
     */
    private function parseRanges(array $ranges): array
    {
        return array_map(function ($range) {
            if (str_contains($range, '+')) {
                $min = (int)trim($range, '+');
                return ['min' => $min, 'max' => null];
            }

            if (str_contains($range, '-')) {
                [$min, $max] = explode('-', $range);
                return ['min' => (int)$min, 'max' => (int)$max];
            }

            $num = (int)$range;
            return ['min' => $num, 'max' => $num];
        }, $ranges);
    }

    /**
     * 检测同一楼层同一区域类型内的冲突
     */
    private function checkSameLayerConflicts(&$conflicts, $parsedAreas, $layerId): void
    {
        foreach ($parsedAreas as $areaType => $ranges) {
            $rangeCount = count($ranges);
            for ($i = 0; $i < $rangeCount; $i++) {
                for ($j = $i + 1; $j < $rangeCount; $j++) {
                    if ($this->isRangeOverlap($ranges[$i], $ranges[$j])) {
                        $conflicts[] = sprintf(
                            '楼层 %d: %s区域内 [%s] 与 [%s] 重叠',
                            $layerId,
                            $areaType,
                            $this->formatRange($ranges[$i]),
                            $this->formatRange($ranges[$j])
                        );
                    }
                }
            }
        }
    }

    /**
     * 检测不同楼层同类型区域冲突
     */
    private function checkCrossLayerConflicts(&$conflicts, $allParsedLayers): void
    {
        $typeMap = [];
        foreach ($allParsedLayers as $layerId => $parsedAreas) {
            foreach ($parsedAreas as $type => $ranges) {
                $typeMap[$type] = array_merge($typeMap[$type] ?? [], $ranges);
            }
        }

        foreach ($typeMap as $type => $ranges) {
            foreach ($ranges as $i => $rangeA) {
                foreach ($ranges as $j => $rangeB) {
                    if ($i !== $j && $this->isRangeOverlap($rangeA, $rangeB)) {
                        $conflicts[] = sprintf(
                            '跨楼层: %s[%s] 与 %s[%s] 重叠',
                            $type,
                            $this->formatRange($rangeA),
                            $type,
                            $this->formatRange($rangeB)
                        );
                    }
                }
            }
        }
    }

    /**
     * 判断两个范围是否重叠
     */
    private function isRangeOverlap($a, $b): bool
    {
        return ($a['max'] === null || $b['min'] <= $a['max']) &&
            ($b['max'] === null || $a['min'] <= $b['max']);
    }

    /**
     * 格式化范围显示
     */
    private function formatRange($range): string
    {
        return $range['max'] ?
            sprintf('%d-%d', $range['min'], $range['max']) :
            $range['min'] . '+';
    }

    /**
     * 输出冲突信息
     */
    private function outputConflicts($conflicts): void
    {
        $this->error('发现储位冲突：');
        foreach (array_unique($conflicts) as $msg) {
            $this->warn("- {$msg}");
        }
    }
}
// @codingStandardsIgnoreEnd
