<?php

namespace App\Services\Global\SingletonPool;

class PoolShippingChannel extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        //return $this->verifyClass(ShippingChannel::class, $value);
        return null;
    }
}
