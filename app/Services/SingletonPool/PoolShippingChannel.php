<?php

namespace App\Services\SingletonPool;

use App\ShippingChannel;
use Exception;

class PoolShippingChannel extends SingletonPoolAbstract
{
    protected function verifySetting($value): ?string
    {
        //return $this->verifyClass(ShippingChannel::class, $value);
        return null;
    }
}
