<?php

namespace App\Services\Logistics\Chukouyi;

/**
 * @deprecated 出口易不再合作，已经在父类 DirectOrder 中记录了废弃日志
 */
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
