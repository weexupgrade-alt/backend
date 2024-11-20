<?php

namespace App;

/**
 * @deprecated 需要作废
 */
class BulkWarehousesPutCommodityBatchDeprecated extends PutawayWarehouseCommodityBatch
{

    protected $table = 'putaway_warehouse_commodity_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
