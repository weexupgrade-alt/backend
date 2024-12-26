<?php

namespace App\Services\SingletonPool;

use App\DataCaches;

class PoolDataCaches extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return $this->verifyClass(DataCaches::class, $value);
    }
}
