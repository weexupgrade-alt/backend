<?php

namespace App\Services\Logistics\Chukouyi;

class USPS extends DirectOrder
{
    protected static $accessTokenKey = 'usps_access_token';
    protected static $refreshTokenKey = 'usps_refresh_token';

    protected static $shippingChannelKey = 'USPS';
    protected static $shippingChannelName = 'usps';

    public function setBillThirdPartyInApi($key = null)
    {
    }
}
