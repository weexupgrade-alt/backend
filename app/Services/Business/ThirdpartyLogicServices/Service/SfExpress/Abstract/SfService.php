<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract;

use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfCommodityService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfCustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfInboundOrdersService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfTransferOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business\SfUserService;

abstract class SfService
{
    public const SERVICE_MAP = [
        SfCommodity::class          => SfCommodityService::class,
        SfUser::class               => SfUserService::class,
        SfCustomerLabelOrder::class => SfCustomerLabelOrderService::class,
        SfInboundOrder::class       => SfInboundOrdersService::class,
        SfTransferOrder::class      => SfTransferOrderService::class
    ];

    /**
     * 公共参数校验规则
     */
    public static array $commonRules = [];

    /**
     * 获取验证规则
     */
    public static function getValidateRules(array $rules = []): array
    {
        return array_merge(static::$commonRules, $rules);
    }

    public static function getService($type)
    {
        if (isset(static::SERVICE_MAP[$type])) {
            $serviceName = static::SERVICE_MAP[$type];
            return app($serviceName);
        }
    }
}
