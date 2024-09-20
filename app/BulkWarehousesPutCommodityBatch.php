<?php

namespace App;

class BulkWarehousesPutCommodityBatch extends WarehousesPutCommodityBatch
{

    protected $table = 'v2_warehouse_putaway_commodity_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
