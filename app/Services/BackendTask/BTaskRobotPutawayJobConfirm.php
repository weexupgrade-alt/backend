<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use Illuminate\Database\Eloquent\Builder;

class BTaskRobotPutawayJobConfirm extends BackendTaskService
{
    public const TYPE = 'robot_putaway_job_confirm';

    protected static $type = self::TYPE;

    protected static $targetType = RobotPutawayJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'confirmJob';

    protected static $operationList = ['confirmJob','cancelJob'];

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
        $job = RobotPutawayJob::find($targetId);
        if (!$job) {
            throw new LogicException('未找到任务:' . $targetId);
        }
        $job->confirmJob();

        return 1;
    }
}
