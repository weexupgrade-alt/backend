<?php

namespace App\Services\Business\Inventory;

trait AssignWarehouse
{
    use CurrentWarehouse;

    protected static $autoAssignWarehouse = true;

    public function autoAssignWarehouse()
    {
        return static::$autoAssignWarehouse;
    }

    public static function enableAutoAssignWarehouse()
    {
        static::$autoAssignWarehouse = true;
    }

    public static function disableAutoAssignWarehouse()
    {
        static::$autoAssignWarehouse = false;
    }

    public function assignWarehouseID()
    {
        if (isset($this->warehouse_id)) {
            return $this->warehouse_id;
        }

        $this->warehouse_id = static::currentWarehouse();
    }

    public static function bootAssignWarehouse()
    {
        static::observe(new AssignWarehouseObserver());
    }
}
