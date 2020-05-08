<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class WarehouseCommodityWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            '条码',
            'SKU',
            '客户ID',
            '申报中文名称',
            '申报英文名称',
            '在库总数量',
            '分拣占用数量',
            '缺货数量',
            '流通区数量',
            '流通区位置',
            '密集区数量',
            '密集区位置',
        ];
    }

    private function getStockOutCount($item, $warehouseId)
    {
        $remainCount = $item->totalCountByWarehouse($warehouseId) - $item->need_count;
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
            $res[] = [
                $item->barCode,
                $item->SKU,
                $item->user_id,
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->totalCountByWarehouse($warehouseId),
                $item->sortingCountByWarehouse($warehouseId),
                $this->getStockOutCount($item, $warehouseId),
                $item->rackCountByWarehouse($warehouseId),
                ($item->rackContainerIdByWarehouse($warehouseId) ?? '无'),
                $item->stackCountByWarehouse($warehouseId),
                $item->stackContainerIdByWarehouse($warehouseId),
            ];
        }

        return $res;
    }
}
