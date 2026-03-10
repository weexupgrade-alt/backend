<?php

namespace App\Resolvers;

use App\Helper;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Resolvers\IpAddressResolver as ResolversIpAddressResolver;

class IpAddressResolver extends ResolversIpAddressResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve(Auditable $auditable): string
    {
        return Helper::getIp() ?: Request::ip();
    }
}
