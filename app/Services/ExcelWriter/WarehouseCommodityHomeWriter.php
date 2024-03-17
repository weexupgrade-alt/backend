<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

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
            trans('warehouse-commodities.out-of-stock-quantity')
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
            $res[] = [
                $this->data['warehouseCode'],
                $item->barCode,
                $item->SKU,
                $item->declareChineseName,
                $item->declareEnglishName,
                $item->weight,
                $item->in_stock_count,
                $item->shipping_count,
                $this->getStockOutCount($item)
            ];
        }

        return $res;
    }
}
