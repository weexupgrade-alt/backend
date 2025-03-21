<?php

namespace App\Services\Global\SingletonPool;

class PoolAdminUserOwnUsers extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return is_array($value) ? null : 'must array';
    }
}
