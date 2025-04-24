<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\CommodityDiscard;
use App\Exceptions\LogicException;
use App\Http\Requests\Admin\ActivityLogController\ListRequest;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\Services\Internal\DataCompass\DataCompassService;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;

class ActivityLogController extends BaseController
{
    /**
     * 数据罗盘 用户操作日志接口
     * @param ListRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * @throws \Illuminate\Validation\ValidationException
     */
    public function list(ListRequest $request)
    {
        $logNameTypeMaps = [
            'commodity' => [
                'subject_type' => Commodity::class
            ],
            'inboundOrder' => [
                'subject_type' => InboundOrder::class,
            ],
            'outboundOrder' => [
                'subject_type' => OutboundOrder::class . ',' . BulkOutboundOrder::class,
            ],
            'warehouseStorage' => [
                'subject_type' => WarehouseStorage::class . ',' . WarehouseStorageBoxCommodity::class,
            ],
            'returnOrder' => [
                'subject_type' => ReturnOrder::class,
            ],
            'returnPlanEntry' => [
                'subject_type' => ReturnPlanEntry::class,
            ],
            'commodityDiscard' => [
                'subject_type' => CommodityDiscard::class,
            ],
            'returnPlanEntryError' => [
                'subject_type' => ReturnPlanEntryError::class,
            ],
        ];
        $logName = $request->input('log_name', 'commodity');
        $identifier = $request->input('identifier');
        $causerType = $request->input('causer_type');
        $causerId = $request->input('causer_id');
        if (!isset($logNameTypeMaps[$logName])) {
            throw new LogicException(Helper::trans('activity-log.param.error', ['param' => 'log_name']));
        }
        $subjectType = $logNameTypeMaps[$logName]['subject_type'];
        $page = $request->input('page', 1);
        $perPage = $request->input('perPage', 20);

        //储位需要转换成格式：仓库ID-区域-储位号
        if ($logName == 'warehouseStorage') {
            $warehouseStorageInfo = WarehouseStorage::query()->find($identifier);
            if ($warehouseStorageInfo) {
                $identifier = sprintf('%s-%s-%s', $warehouseStorageInfo->warehouse_id, $warehouseStorageInfo->storage_area, $warehouseStorageInfo->container_id);
            }
        }
        /**
         * @var DataCompassService $dataCompassService
         */
        $dataCompassService = app(DataCompassService::class);
        $data = $dataCompassService->activityLogList($logName, $identifier, $subjectType, $page, $perPage, $causerType, $causerId);
        return $this->response($data);
    }
}
