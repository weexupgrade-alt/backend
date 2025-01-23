<?php

namespace App\Services\SingletonPool;

class PoolIsFirstEntry extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return is_bool($value) ? null : 'must bool';
    }
}
