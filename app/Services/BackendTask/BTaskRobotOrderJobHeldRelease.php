<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Models\RobotOrderJob;
use Exception;
use Illuminate\Database\Eloquent\Builder;

class BTaskRobotOrderJobHeldRelease extends BackendTaskService
{
    public const TYPE = 'robot_order_job_held_release';

    protected static $type = self::TYPE;

    protected static $targetType = RobotOrderJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'heldRobotOrderJobRlease';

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
            $robotOrderJob->holdRelease();
        } catch (\Throwable $th) {
            throw new Exception($th->getMessage());
        }

        return 1;
    }
}
