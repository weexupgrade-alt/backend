<?php

namespace App\Services\Logistics;

// 开仓了
class ZiptoUSPS extends Kaicangle\DirectOrder
{
    public function setBillThirdParty($key = null)
    {
    }
}

// 出口易
// class ZiptoUSPS extends Chukouyi\DirectOrder
// {
//     protected static $accessTokenKey = 'zipto_usps_access_token';
//     protected static $refreshTokenKey = 'zipto_usps_refresh_token';

//     protected static $shippingChannelKey = 'ZIPTO_USPS';
//     protected static $shippingChannelName = 'zipto_usps';

//     public function setBillThirdParty($key = null)
//     {
//     }
// }
