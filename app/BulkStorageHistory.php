<?php

namespace App;

use App\Services\Charge\Manager\BulkStorageHistoryManager;

/**
 * App\BulkStorageHistory
 * @property int $id
 * @property int $container_id
 * @property int $user_id
 * @property string $type
 * @property string $source
 * @property string $currency
 */
class BulkStorageHistory extends WarehouseStorageHistory
{
    protected $table = 'warehouse_storage_histories';

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }
}
