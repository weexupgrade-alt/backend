<?php

namespace App\Services\Inventory\Logger;

use App\Services\SnowflakeService;

class LogBuilder
{

    protected $requestId;

    public function __construct()
    {
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
    }
}
