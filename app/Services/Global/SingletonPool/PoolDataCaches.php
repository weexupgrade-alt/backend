<?php

namespace App\Services\Global\SingletonPool;

use App\DataCaches;

class PoolDataCaches extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return $this->verifyClass(DataCaches::class, $value);
    }
}
