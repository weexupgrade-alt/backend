<?php

namespace App\Services\ExcelWriter;

use App\WarehouseStorageBoxCommodity;

class BulkWarehouseCommodityHomeWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '仓库',
            '条码',
            'SKU',
            '客户ID',
            '申报中文名称',
            '申报英文名称',
            '头程上架数',
            '小包转存数',
            '退仓数',
            '在库总数量',
            '批次上架时间',
            '批次库存数',
            '批次库龄（天）',
        ];
    }

    protected function transform(): array
    {
        $res = [];
        $warehouseId = $this->data['warehouseId'];

        foreach ($this->data['resources'] as $item) {
            // 查询批次，按批次返回数据
            $batches = WarehouseStorageBoxCommodity::query()->where('commodity_id', $item->id)->where('mounted_count', '>', 0) /** @phpstan-ignore-line */
                // 根据关联到的 bulk_storage_boxes 及 bulk_warehouse_storages 表的 warehouse_id 来筛选
                ->whereHas('box', function ($query) use ($warehouseId) {
                    $query->whereHas('container', function ($query) use ($warehouseId) {
                        $query->where('warehouse_id', $warehouseId);
                    });
                })
                ->orderByDesc('put_on_at')
                ->get();

            // 没有批次(库存)的情况，也需要导出，所以这里虚构一条记录
            // https://github.com/zipto/backend-app/issues/2567
            if ($batches->isEmpty()) {
                $res[] = [
                    $this->data['warehouseCode'],
                    $item->barCode,
                    $item->SKU,
                    $item->user_id,
                    $item->declareChineseName,
                    $item->declareEnglishName,
                    $item->in_stock_count_detail['bulk_warehouse_entry'],
                    $item->in_stock_count_detail['from_commodity'],
                    $item->in_stock_count_detail['return_plan_entry'],
                    $item->in_stock_count,
                    '-',
                    '-',
                    '-',
                ];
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
                    $item->user_id,
                    $item->declareChineseName,
                    $item->declareEnglishName,
                    $item->in_stock_count_detail['bulk_warehouse_entry'],
                    $item->in_stock_count_detail['from_commodity'],
                    $item->in_stock_count_detail['return_plan_entry'],
                    $item->in_stock_count,
                    $batch->put_on_at,
                    $batch->mounted_count,
                    $batch->storage_age,
                ];
            }
        }

        return $res;
    }
}
