<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Manifest;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Database\Eloquent\Builder;

class BTaskCreateManifests extends BackendTaskService
{
    public const TYPE = 'create_manifests';

    protected static $type = self::TYPE;

    protected static $targetType = OutboundOrder::class;

    protected static $userType = AdminUser::class;

    public static function validTargetsQuery(Builder $query)
    {
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        try {
            // 获取backend_task中params
            $warehouseId = $this->model->params['currentWarehouseId'];
            if (empty($warehouseId)) {
                throw new LogicException(Helper::trans('b-task-create-manifests.do-job.warehouse-id-empty'));
            }
            $warehouseCode = Warehouse::find($warehouseId)->code;
            if (true === Manifest::createManifests($warehouseId)) {
                // @codingStandardsIgnoreLine
                Helper::WriteLog('zipto_sales', '仓库 ' . $warehouseCode . ' [DHL] Manifests Url: 生成成功');
            }
        } catch (\Throwable $th) {
            Helper::WriteLog('zipto_sales', '[DHL] Manifests Url: ' . $th->getMessage());
            throw new LogicException(Helper::trans('b-task-create-manifests.do-job.manifests-url', ['message' => $th->getMessage()]));
        }

        return 1;
    }
}
