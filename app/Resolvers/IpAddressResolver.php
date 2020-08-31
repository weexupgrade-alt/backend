<?php

namespace App\Resolvers;

use App\Helper;

class IpAddressResolver implements \OwenIt\Auditing\Contracts\IpAddressResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve(): string
    {
        return Helper::getIp();
    }
}
