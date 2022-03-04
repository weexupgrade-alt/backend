<?php

namespace App\Services\SingletonPool;

use App\Warehouse;
use Exception;

class PoolAdminUserOwnUsers extends SingletonPoolAbstract
{
    protected function verifySetting($value) :?string
    {
        return is_array($value) ? null : 'must array';
    }
}
