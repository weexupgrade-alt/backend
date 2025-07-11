<?php

namespace App\Services\Business\AsyncTask\ExcelWriter\Service\Warehouse;

use App\Services\Business\AsyncTask\ExcelWriter\Service\DefaultWriter;

class InventoryLogWriter extends DefaultWriter
{
    protected function header(): array
    {
        return [
            trans('inventory-logs.warehouse'),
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
                $item->warehouse->code,
                $item->created_at->format('Y-m-d H:i:s'),
                $item->commodity->barCode,
                $item->commodity->SKU,
                $item->add_quantity,
                $item->deduce_quantity,
                $item->before_quantity,
                $item->after_quantity,
                $item->total_quantity,
                $item->humanChangeMethod(),
                $item->remark,
            ];
        }

        return $res;
    }
}
