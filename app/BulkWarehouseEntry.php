<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use Carbon\Carbon;
use App\Traits\HasStateTable;
use App\Services\Charge\IChargeable;
use App\Services\Inventory\AssignWarehouse;

class BulkWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasStateTable, AssignWarehouse;

    private $chargeManager = null;

    protected $casts = [
        'state_table' => 'array',
    ];

    public static function orderIdPrefix()
    {
        return 'BA';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function boxes()
    {
        return $this->hasMany(BulkWarehouseEntryBox::class, 'entry_id');
    }

    public function items()
    {
        return $this->hasManyThrough(
            BulkWarehouseEntryBoxItem::class,
            BulkWarehouseEntryBox::class,
            'entry_id',
            'box_id'
        );
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table, [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\BulkWarehouseEntryManager(
                $this
            );
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-entries.full-access",
            $currentWarehouse
        );
    }

    public function hasWarehouseDataAccess()
    {
        return true;
    }
}
