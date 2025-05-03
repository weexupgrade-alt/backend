<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract;

use App\Models\Temu\TemuCooperationTrace;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryReturnOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuCooperationService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryBatchOrderListService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryBatchOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryBulkBatchOrderListService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryBulkBatchOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryDeliveryFeeCalcService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryEntryService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuQueryReturnOrderService;

abstract class TemuService
{
    public const SERVICE_MAP = [
        TemuQueryEntries::class => TemuQueryEntryService::class,
        TemuQueryReturnOrder::class => TemuQueryReturnOrderService::class,
        TemuQueryBatchOrder::class => TemuQueryBatchOrderService::class,
        TemuQueryBatchOrderList::class => TemuQueryBatchOrderListService::class,
        TemuQueryBulkBatchOrder::class => TemuQueryBulkBatchOrderService::class,
        TemuQueryBulkBatchOrderList::class => TemuQueryBulkBatchOrderListService::class,
        TemuCooperationTrace::class => TemuCooperationService::class,
        TemuQueryDeliveryFeeCalc::class => TemuQueryDeliveryFeeCalcService::class,
    ];

    /**
     * 公共参数校验规则
     */
    public static array $commonRules = [
        'cw_app_key' => 'nullable|alpha_dash',
        'interface_type' => 'nullable|string',
        'source_app_key' => 'nullable|alpha_dash',
        'target_app_key' => 'nullable|alpha_dash',
        'scene_id' => 'nullable'
    ];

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
            return new $serviceName();
        }
    }
}
