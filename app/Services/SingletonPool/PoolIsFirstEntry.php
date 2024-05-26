<?php

namespace App\Services\SingletonPool;

use App\Warehouse;
use Exception;

class PoolIsFirstEntry extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return is_bool($value) ? null : 'must bool';
    }
}
