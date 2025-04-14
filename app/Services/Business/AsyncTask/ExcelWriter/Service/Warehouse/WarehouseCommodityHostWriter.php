<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;
use App\WarehouseStorageBoxCommodity;

class WarehouseCommodityHostWriter extends DefaultWriter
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
            trans('warehouse-commodities.in-stock-quantity'),//在库总数量
            trans('warehouse-commodities.shipping-quantity'),//在途数量
            trans('warehouse-commodities.out-of-stock-quantity'),//缺货数量
            '非转运总数',
            //以下3个字段为合并大宗的字段
            '头程上架数',
            '小包转存数',
            '退仓数',
            '批次上架时间',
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
            $batches = WarehouseStorageBoxCommodity::query()
                ->where('commodity_id', $item->id)
                ->whereNull('released_at')
                ->where('warehouse_id', $warehouseId)
                ->orderByDesc('put_on_at')
                ->get();

            // 没有批次(库存)的情况，也需要导出，所以这里虚构一条记录
            // https://github.com/zipto/backend-app/issues/2567
            if ($batches->isEmpty()) {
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
                    $item->in_stock_count_detail['non_transport'] ?? '0',
                    $item->in_stock_count_detail['bulk_warehouse_entry'],
                    $item->in_stock_count_detail['from_commodity'],
                    $item->in_stock_count_detail['return_plan_entry'],
                    '-',
                    '-',
                    '-',
                ];
                continue;
            }

            /** @var WarehouseStorageBoxCommodity $batch */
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
                    $item->in_stock_count_detail['non_transport'] ?? '0',
                    $item->in_stock_count_detail['warehouse_entry_total']
                    ?? $item->in_stock_count_detail['bulk_warehouse_entry'],
                    $item->in_stock_count_detail['from_commodity'],
                    $item->in_stock_count_detail['return_plan_entry'],
                    $batch->put_on_at,
                    $batch->mounted_count,
                    $batch->storage_age,
                ];
            }
        }

        return $res;
    }
}
