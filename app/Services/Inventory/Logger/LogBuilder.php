<?php

namespace App\Services\Inventory\Logger;

use App\Helper;
use App\Services\SnowflakeService;

/**
 * @deprecated 大宗小包合并进行废弃大宗所有出入库文件。统一使用小包库日志记录类
 */
class LogBuilder
{
    protected $requestId;

    public function __construct()
    {
        Helper::deprecatedLog('LogBuilder');
        $this->requestId = SnowflakeService::getInstance()->getRequestId();
    }
}
