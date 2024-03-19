<?php

namespace App\Services\ExcelWriter;

use App\Warehouse;
use App\WarehousesStorage;

class WarehouseCommodityWriter extends DefaultWriter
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
            '在库总数量',
            '分拣占用数量',
            '缺货数量',
            '流通区储位',
            '流通区库存',
            '密集区储位',
            '密集区库存',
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


    private function getStackContainerAndCount($item)
    {
        if (!$item->has_container_stack) {
            return [];
        }
        return WarehousesStorage::where([
            'commodity_id' => $item->id,
            'warehouse_id' => $item->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
        ])->get();
    }

    protected function transform(): array
    {
        $res = [];
        foreach ($this->data['resources'] as $item) {
            $stackContainers = $this->getStackContainerAndCount($item);
            $firstLine = true;
            foreach ($stackContainers as $stackContainer) {
                if ($firstLine) {
                    $res[] = [
                        $this->data['warehouseCode'],
                        $item->barCode,
                        $item->SKU,
                        $item->user_id,
                        $item->declareChineseName,
                        $item->declareEnglishName,
                        $item->in_stock_count,
                        $item->sorting_count,
                        $this->getStockOutCount($item),
                        $item->has_container_rack ? $item->container_rack['container_id'] : '-',
                        $item->has_container_rack ? $item->container_rack['total_mounted_count'] : '-',
                        $stackContainer->container_id,
                        $stackContainer->total_mounted_count,
                    ];
                    $firstLine = false;
                } else {
                    // 多个密集区储位的情况，只需第一行显示货物信息，其余行只显示密集区储位和库存
                    $res[] = [
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        '',
                        $stackContainer->container_id,
                        $stackContainer->total_mounted_count,
                    ];
                }
            }
        }

        return $res;
    }
}
