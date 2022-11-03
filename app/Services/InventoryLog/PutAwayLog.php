<?php

namespace App\Services\InventoryLog;

use App\InventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

class PutAwayLog implements InventoryLogInterface
{
    private $data;

    public function __construct(WarehousesStorageCommodity $storageCommodity,WarehousesStorage $container)
    {
        $this->data = [
            'storage_area' => $storageCommodity->id,
            'changeMethod' => $changeMethod,
            'beforeQuantity' => $beforeQuantity,
            'afterQuantity' => $afterQuantity,
            'addQuantity' => $count,
            'deduceQuantity' => 0,
            'containerId' => $container->container_id,
            'commodityId' => $container->commodity_id,
            'user_id' => $storageCommodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'remark' => $remark,
            'total_quantity' => $afterQuantity
        ];
    }

    public function log()
    {
        InventoryLog::create([
            'storage_area' => $storageCommodity->id,
            'changeMethod' => $changeMethod,
            'beforeQuantity' => $beforeQuantity,
            'afterQuantity' => $afterQuantity,
            'addQuantity' => $count,
            'deduceQuantity' => 0,
            'containerId' => $container->container_id,
            'commodityId' => $container->commodity_id,
            'user_id' => $storageCommodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'remark' => $remark,
            'total_quantity' => $afterQuantity
        ]);
    }
}
