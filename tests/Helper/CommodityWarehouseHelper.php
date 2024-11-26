<?php

namespace Tests\Helper;

use App\CommodityWarehouse;

trait CommodityWarehouseHelper
{
    function commodityWarehouseCreateOrUpdate(array $attributes = [])
    {
        $commodityWarehouse = CommodityWarehouse::query()->where([
            'commodity_id' => $attributes['commodity_id'] ?? 0,
            'warehouse_id' => $attributes['warehouse_id'] ?? 0,
        ])->first();
        if ($commodityWarehouse) {
            $commodityWarehouse->update($attributes);
            return $commodityWarehouse;
        } else {
            return factory(CommodityWarehouse::class)->create($attributes);
        }
    }
}
