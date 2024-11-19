<?php

namespace App;

class BulkWarehousesPutCommodityBatch extends PutawayWarehouseCommodityBatch
{

    protected $table = 'putaway_warehouse_commodity_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
