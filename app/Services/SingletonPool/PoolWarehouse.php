<?php

namespace App\Services\SingletonPool;

use App\Warehouse;
use Exception;

class PoolWarehouse extends SingletonPoolAbstract
{
    protected function verifySetting($value) :?string
    {
        return $this->verifyClass(Warehouse::class, $value);
    }
}
