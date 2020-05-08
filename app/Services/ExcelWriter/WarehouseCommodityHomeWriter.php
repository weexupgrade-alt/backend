<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class WarehouseCommodityHomeWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            trans('warehouse-commodities.barcode'),
            'SKU',
            trans('warehouse-commodities.chinese-name'),
            trans('warehouse-commodities.english-name'),
            trans('warehouse-commodities.weight'),
            trans('warehouse-commodities.in-stock-quantity'),
            trans('warehouse-commodities.shipping-quantity'),
            trans('warehouse-commodities.out-of-stock-quantity'),
        ];
    }

    private function getInStockCount($item, $warehouseId)
    {
        return $item->totalCountByWarehouse($warehouseId);
    }

    private function getShippingCount($item, $warehouseId)
    {
        return $item->shippingCount($warehouseId);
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
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->weight,
                $this->getInStockCount($item, $warehouseId),
                $this->getShippingCount($item, $warehouseId),
                $this->getStockOutCount($item, $warehouseId),
            ];
        }

        return $res;
    }
}
