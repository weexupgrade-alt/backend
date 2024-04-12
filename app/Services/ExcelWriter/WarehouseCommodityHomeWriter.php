<?php

namespace App\Services\ExcelWriter;

use App\WarehousesStorageCommodity;

class WarehouseCommodityHomeWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '仓库',
            trans('warehouse-commodities.barcode'),
            'SKU',
            trans('warehouse-commodities.chinese-name'),
            trans('warehouse-commodities.english-name'),
            trans('warehouse-commodities.weight'),
            trans('warehouse-commodities.in-stock-quantity'),
            trans('warehouse-commodities.shipping-quantity'),
            trans('warehouse-commodities.out-of-stock-quantity'),
            '批次创建时间',
            '批次库存数',
            '批次库龄（天）',
        ];
    }

    private function getStockOutCount($item)
    {
        $remainCount = $item->in_stock_count - $item->need_count;
        if ($remainCount < 0) {
            return -$remainCount;
        }
        return 0;
    }

    protected function transform(): array
    {
        $res = [];
        $warehouseId = $this->data['warehouseId'];

        foreach ($this->data['resources'] as $item) {
            $item->out_of_sotck_count = $this->getStockOutCount($item);

            // 查询批次，按批次返回数据
            $batches = WarehousesStorageCommodity::query()
                ->where('commodity_id', $item->id)
                ->where('user_id', \auth()->id())
                ->where('warehouse_id', $warehouseId)
                ->orderByDesc('created_at')
                ->get();

            /** @var WarehousesStorageCommodity $batch */
            foreach ($batches as $batch) {
                // 计算库龄
                /** @psalm-suppress UndefinedMagicPropertyAssignment */
                $batch->storage_age =  $batch->putOnDays(); /** @phpstan-ignore-line */

                $res[] = [
                    $this->data['warehouseCode'],
                    $item->barCode,
                    $item->SKU,
                    $item->declareChineseName,
                    $item->declareEnglishName,
                    $item->weight,
                    $item->in_stock_count,
                    $item->shipping_count,
                    $item->out_of_sotck_count,
                    $batch->created_at,
                    $batch->mounted_count,
                    $batch->storage_age,
                ];
            }
        }

        return $res;
    }
}
