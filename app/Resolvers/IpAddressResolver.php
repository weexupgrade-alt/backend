<?php

namespace App\Resolvers;

use App\Helper;
use Illuminate\Support\Facades\Request;

class IpAddressResolver implements \OwenIt\Auditing\Contracts\IpAddressResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve(): string
    {
        return Helper::getIp() ?: Request::ip();
    }
}
