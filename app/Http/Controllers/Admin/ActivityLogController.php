<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\WarehouseStorage;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\ActivityLogController\ListRequest;
use App\InboundOrder;
use App\Services\DataCompass\DataCompassService;
use Illuminate\Support\Arr;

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
            'outboundOrder'=>[
                'subject_type' => OutboundOrder::class.','.BulkOutboundOrder::class,
            ],
            'warehouseStorage'=>[
                'subject_type' => WarehouseStorage::class,
            ],
        ];
        $logName = $request->input('log_name', 'commodity');
        $identifier = $request->input('identifier');
        $causerType = $request->input('causer_type');
        $causerId = $request->input('causer_id');
        if (!isset($logNameTypeMaps[$logName])) {
            throw new LogicException("log_name参数暂不支持");
        }
        $subjectType = $logNameTypeMaps[$logName]['subject_type'];
        $page = $request->input('page', 1);
        $perPage = $request->input('perPage', 20);
        /**
         * @var DataCompassService $dataCompassService
         */
        $dataCompassService = app(DataCompassService::class);
        $data = $dataCompassService->activityLogList($logName, $identifier, $subjectType, $page, $perPage, $causerType, $causerId);
        return $this->response($data);
    }
}
