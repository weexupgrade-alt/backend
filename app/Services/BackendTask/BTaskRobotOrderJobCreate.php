<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\BatchOutboundOrder;
use App\Exceptions\LogicException;
use Illuminate\Database\Eloquent\Builder;

class BTaskRobotOrderJobCreate extends BackendTaskService
{
    public const TYPE = 'robot_order_job_create';

    protected static $type = self::TYPE;

    protected static $targetType = BatchOutboundOrder::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'createRobotOrderJob';

    public static function validTargetsQuery(Builder $query)
    {
        return '';
    }

    protected function validAndInitData(array $originTargets, $user, array $originParams): array
    {
        return $this->_defaultValidAndInitData($originTargets, $user, $originParams);
    }

    protected function doJob($targetId, &$target): int
    {
        try {
            /** @var BatchOutboundOrder $job */
            $job = BatchOutboundOrder::query()->where('id', $targetId)->firstOrFail();
            $job->createRobotOrderJob($this->model->user_id, $this->model->params['isHold']);
        } catch (\Throwable $th) {
            throw new LogicException($th->getMessage());
        }

        return 1;
    }
}
