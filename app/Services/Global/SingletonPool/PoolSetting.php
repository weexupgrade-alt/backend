<?php

namespace App\Services\Global\SingletonPool;

use App\Setting;

class PoolSetting extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        \App\Helper::deprecatedLog('Setting::PoolSetting-verifySetting');
        return $this->verifyClass(Setting::class, $value);
    }
}
