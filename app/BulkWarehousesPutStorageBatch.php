<?php

namespace App;

class BulkWarehousesPutStorageBatch extends PutawayWarehouseStorageBatch
{
    protected $table = 'putaway_warehouse_storage_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
