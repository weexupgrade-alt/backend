<?php

namespace App\Services\Global\SingletonPool;

class PoolIsFirstEntry extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return is_bool($value) ? null : 'must bool';
    }
}
