<?php

namespace App\Services\SingletonPool;

use App\DataCaches;
use Exception;

class PoolDataCaches extends SingletonPoolAbstract
{
    protected function verifySet($value) :?string {
        return $this->verifyClass(DataCaches::class, $value);
    }
}
