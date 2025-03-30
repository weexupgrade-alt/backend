<?php

namespace App\Services\Global\SingletonPool;

use App\Warehouse;

class PoolWarehouse extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return $this->verifyClass(Warehouse::class, $value);
    }
}
