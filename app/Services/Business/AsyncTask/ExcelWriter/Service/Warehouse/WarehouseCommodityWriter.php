<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;
use App\Warehouse;
use App\WarehouseStorage;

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
            '非转运总数',
            '缺货数量',
            '流通区储位',
            '流通区库存',
            '密集区储位',
            '密集区库存',
            //合并大宗的字段
            '头程上架数',
            '小包转存数',
            '退仓数',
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
        return WarehouseStorage::where([
            'commodity_id' => $item->id,
            'warehouse_id' => $item->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
        ])->get();
    }

    protected function transform(): array
    {
        $res = [];
        foreach ($this->data['resources'] as $item) {
            $item->warehouse_id = $this->data['warehouseId'];
            $stackContainers = $this->getStackContainerAndCount($item);
            // 没有或只有一个密集区储位的情况
            $res[] = [
                $this->data['warehouseCode'],
                $item->barCode,
                $item->SKU,
                $item->user_id,
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->in_stock_count,
                $item->sorting_count,
                $item->in_stock_count_detail['non_transport'] ?? '0',
                $this->getStockOutCount($item),
                $item->has_container_rack ? $item->container_rack['container_id'] : '-',
                $item->has_container_rack ? $item->container_rack['total_mounted_count'] : '-',
                isset($stackContainers[0]) ? $stackContainers[0]->container_id : '-',
                isset($stackContainers[0]) ? $stackContainers[0]->total_mounted_count : '-',
                $item->in_stock_count_detail['warehouse_entry_total']
                ?? $item->in_stock_count_detail['bulk_warehouse_entry'],
                $item->in_stock_count_detail['from_commodity'],
                $item->in_stock_count_detail['return_plan_entry'],
            ];
            if (count($stackContainers) > 1) {
                // 多个密集区储位的情况，只需第一行显示货物信息，其余行只显示密集区储位和库存
                unset($stackContainers[0]); // 第一个密集区储位已在第一行显示
                foreach ($stackContainers as $stackContainer) {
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
                        '',
                        '',
                        '',
                    ];
                }
            }
        }
        return $res;
    }
}
