<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class BTaskRobotOrderJobCancel extends BackendTaskService
{
    public const TYPE = 'robot_order_job_cancel';

    protected static $type = self::TYPE;

    protected static $targetType = RobotOrderJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'cancelRobotOrderJob';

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
            $robotOrderJob = RobotOrderJob::query()
                ->withTrashed()
                ->where('id', $targetId)
                ->first();

            if (!$robotOrderJob) { /** @phpstan-ignore-line */
                throw new LogicException('未找到拣货作业：' . $targetId);
            }

            $requestId = $robotOrderJob->cancel();

            if (config('app.env') == 'testing') {
                return 1;
            }

            for ($i = 0; $i < 10; $i++) {
                \sleep(1);

                $logQuery = RobotEventLog::query()
                    ->where('jobable_type', RobotOrderJob::class)
                    ->where('jobable_id', $targetId)
                    ->where('request_id', $requestId);

                if ($logQuery->clone()->where('event_name', 'CANCELCOMPLETE')->exists()) {
                    return 1;
                }

                if ($logQuery->clone()->where('event_name', 'CANCELREJECT')->exists()) {
                    throw new LogicException('作业取消被拒绝：' . $targetId);
                }
            }
            throw new LogicException("作业取消超时失败：" . $targetId);
        } catch (\Throwable $th) {
            throw new LogicException($th->getMessage());
        }
    }
}
