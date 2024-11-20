<?php

namespace App;

/**
 * @deprecated 需要作废
 */
class BulkWarehousesPutStorageBatchDeprecated extends PutawayWarehouseStorageBatch
{
    protected $table = 'putaway_warehouse_storage_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
