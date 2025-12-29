<?php

namespace App\Console\Commands\Manuals\Init;

use App\PackingMaterial;
use App\PackingMaterialStock;
use App\Warehouse;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
/**
 * 初始化包材库存表
 * - 读取所有启用仓库与所有包材，补齐 packing_material_stocks 记录
 * - 数量初始化为 0；已存在的组合不重复插入
 */
class InitPackingMaterialStocks extends Command
{
    protected $signature = 'manuals:init-packing-material-stocks {--chunk=2000 : 批量插入的每批大小}';
    protected $description = '初始化包材库存：为每个仓库的每种包材创建库存记录（数量=0）';

    public function handle(): int
    {
        $chunkSize = (int)$this->option('chunk');
        $this->info("开始初始化包材库存，chunk={$chunkSize}");

        $warehouseIds = Warehouse::getActiveWarehouses(['id'])->pluck('id')->toArray();
        $materialIds = PackingMaterial::query()->pluck('id')->toArray();

        if (empty($warehouseIds) || empty($materialIds)) {
            $this->warn('仓库或包材列表为空，跳过初始化');
            return self::SUCCESS;
        }

        $this->info('仓库数量：' . count($warehouseIds) . '；包材数量：' . count($materialIds));

        // 查询已存在的组合，避免重复插入
        $existing = PackingMaterialStock::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->whereIn('packing_material_id', $materialIds)
            ->get(['warehouse_id', 'packing_material_id'])
            ->map(function ($row) {
                return $row['packing_material_id'] . '-' . $row['warehouse_id'];
            })->toArray();
        $existingSet = array_flip($existing);
        $this->info('已有记录数：' . count($existing));

        // 组装待插入数据
        $now = now();
        $toInsert = [];
        foreach ($materialIds as $mid) {
            foreach ($warehouseIds as $wid) {
                $key = $mid . '-' . $wid;
                if (!isset($existingSet[$key])) {
                    $toInsert[] = [
                        'packing_material_id' => $mid,
                        'warehouse_id' => $wid,
                        'quantity' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        $this->info('需要插入记录数：' . count($toInsert));
        if (empty($toInsert)) {
            $this->info('无需插入，已完成');
            return self::SUCCESS;
        }

        // 批量插入
        foreach (array_chunk($toInsert, $chunkSize) as $idx => $chunk) {
            foreach ($chunk as $row) {
                PackingMaterialStock::query()->create($row);
            }
            $this->info("已插入第 " . ($idx + 1) . " 批，数量：" . count($chunk));
        }

        $this->info('初始化完成');
        return self::SUCCESS;
    }
}
// @codingStandardsIgnoreEnd
