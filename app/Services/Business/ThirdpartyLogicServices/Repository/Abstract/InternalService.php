<?php

namespace App\Services\Business\ThirdpartyLogicServices\Repository\Abstract;

use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CommodityService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\OutboundOrderService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\ReturnOrderService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\TransferOrderService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\WarehouseEntryService;

abstract class InternalService
{
    public const TYPE_OUTBOUND_ORDER = 'outbound_order';
    public const TYPE_CUSTOMER_LABEL = 'customer_label';
    public const TYPE_RETURN_ORDER = 'return_order';
    public const TYPE_INBOUND_ORDER = 'inbound_order';
    public const TYPE_COMMODITY = 'commodity';
    public const TYPE_TRANSFER = 'transfer';


    public const SERVICE_MAP = [
        self::TYPE_RETURN_ORDER   => ReturnOrderService::class,
        self::TYPE_INBOUND_ORDER  => WarehouseEntryService::class,
        self::TYPE_OUTBOUND_ORDER => OutboundOrderService::class,
        self::TYPE_CUSTOMER_LABEL => CustomerLabelOrderService::class,
        self::TYPE_COMMODITY      => CommodityService::class,
        self::TYPE_TRANSFER       => TransferOrderService::class,
    ];

    public static function getService($type)
    {
        if (isset(static::SERVICE_MAP[$type])) {
            $serviceName = static::SERVICE_MAP[$type];
            return new $serviceName();
        }
    }
}
