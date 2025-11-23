<?php

namespace Tests\old\Helper;

use App\Commodity;
use App\CommodityWarehouse;

trait CommodityWarehouseHelper
{
    public function commodityWarehouseCreateOrUpdate(array $attributes = [], $isCreate = false)
    {
        if (!$isCreate) {
            $commodityId = 0;
            if (isset($attributes['commodity_id'])) {
                $commodityId = $attributes['commodity_id'] instanceof Commodity ? $attributes['commodity_id']->id : $attributes['commodity_id'];
            }
            $commodityWarehouse = CommodityWarehouse::query()->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $attributes['warehouse_id'] ?? 0,
            ])->first();
            if ($commodityWarehouse) {
                $commodityWarehouse->update(array_merge($attributes, ['commodity_id' => $commodityId]));
                return $commodityWarehouse->refresh();
            } else {
                return factory(CommodityWarehouse::class)->create($attributes);
            }
        } else {
            return factory(CommodityWarehouse::class)->create($attributes);
        }
    }
}
