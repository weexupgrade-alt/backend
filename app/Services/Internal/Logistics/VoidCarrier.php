<?php

namespace App\Services\Internal\Logistics;

use App\Exceptions\LogicException;

class VoidCarrier extends Carrier
{
    /**
     * get shipping label from api server
     * @return array label image url and tracking number
     * @throws LogicException
     */
    public function getLabel()
    {
        return null;
    }

    public function getLabelAsync()
    {
        // TODO: Implement getLabelAsync() method.
    }

    public function getChargeAsync()
    {
    }

    public function setBillThirdPartyInApi($key = null)
    {
    }

    public function voidShipping()
    {
        return false;
    }

    public function getLabelInfoForMd5()
    {
    }
}
