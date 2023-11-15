<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotOrderJob;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BTaskRobotOrderJobUpdate extends BackendTaskService
{
    public const TYPE = 'robot_order_job_update';

    protected static $type = self::TYPE;

    protected static $targetType = RobotOrderJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'updateRobotOrderJob';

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
            /** @var RobotOrderJob $robotOrderJob */
            $robotOrderJob = RobotOrderJob::query()->where('id', $targetId)->firstOrFail();
            $res = new Collection($this->model->params['robotJobs']);
            $res = $res->where('id', $targetId)->first();
            $robotOrderJob->updateRobotJob($res);
        } catch (\Throwable $th) {
            throw new Exception($th->getMessage());
        }

        return 1;
    }
}
