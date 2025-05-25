<?php

namespace App\Services\Global\SingletonPool;

use App\Setting;

class PoolSetting extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        return $this->verifyClass(Setting::class, $value);
    }
}
