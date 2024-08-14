<?php

namespace App\Services\Temu\Abstract;

use App\Models\Temu\TemuCooperationTrace;
use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryReturnOrder;
use App\Services\Temu\Business\TemuCooperationService;
use App\Services\Temu\Business\TemuQueryBatchOrderListService;
use App\Services\Temu\Business\TemuQueryBatchOrderService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderListService;
use App\Services\Temu\Business\TemuQueryBulkBatchOrderService;
use App\Services\Temu\Business\TemuQueryDeliveryFeeCalcService;
use App\Services\Temu\Business\TemuQueryEntryService;
use App\Services\Temu\Business\TemuQueryReturnOrderService;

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
        'cw_access_token' => 'nullable|alpha_dash',
        'cw_app_key' => 'nullable|alpha_dash',
        'interface_type' => 'nullable|string',
        'source_app_key' => 'nullable|alpha_dash',
        'target_app_key' => 'nullable|alpha_dash',
        'scene_id' => 'nullable|numeric',
        'sign' => 'nullable|alpha_dash',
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
