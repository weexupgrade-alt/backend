<?php

namespace App;

class BulkWarehousesPutStorageBatch extends WarehousesPutStorageBatch
{
    protected $table = 'v2_warehouse_putaway_storage_batches';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
