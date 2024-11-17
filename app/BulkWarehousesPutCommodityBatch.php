<?php

namespace App;

class BulkWarehousesPutCommodityBatch extends WarehousesPutCommodityBatch
{

    protected $table = 'warehouse_putaway_commodity_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
