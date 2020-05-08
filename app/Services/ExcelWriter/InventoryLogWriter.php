<?php

namespace App\Services\ExcelWriter;

use Illuminate\Http\Response;
use League\Csv\Writer;

class InventoryLogWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            trans('inventory-logs.change-time'),
            trans('inventory-logs.barcode'),
            trans('inventory-logs.sku'),
            trans('inventory-logs.increase'),
            trans('inventory-logs.decrease'),
            trans('inventory-logs.quantity-before-change'),
            trans('inventory-logs.quantity-after-change'),
            trans('inventory-logs.total-quantity'),
            trans('inventory-logs.change-mode'),
            trans('inventory-logs.note'),
        ];
    }

    protected function transform(): array
    {
        $res = [];

        foreach ($this->data as $item) {
            $res[] = [
                $item->created_at,
                $item->commodity->barCode,
                $item->commodity->SKU,
                $item->addQuantity,
                $item->deduceQuantity,
                $item->beforeQuantity,
                $item->afterQuantity,
                $item->total_quantity,
                $item->humanChangeMethod(),
                $item->remark,
            ];
        }

        return $res;
    }
}
