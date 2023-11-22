<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use Illuminate\Database\Eloquent\Builder;

class BTaskRobotWarehouseEntryPutawayJobConfirm extends BackendTaskService
{
    public const TYPE = 'robot_warehouse_entry_putaway_job_confirm';

    protected static $type = self::TYPE;

    protected static $targetType = RobotPutawayJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'confirmJob';

    protected static $retryTimes = 10;

    protected static $sleepTime = 1;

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
        $res = $job->confirmJob();

        for ($i = 0; $i < self::$retryTimes; $i++) {
            sleep(self::$sleepTime);

            $logQuery = RobotEventLog::query()
                    ->where('jobable_type', RobotPutawayJob::class)
                    ->where('request_id', $res['RequestId']);

            if ($logQuery->clone()->where('event_name', 'ACCEPT')->exists()) {
                return 1;
            }
            if ($logQuery->clone()->where('event_name', 'REJECT')->exists()) {
                throw new LogicException('上架任务被拒绝');
            }
        }
        throw new LogicException('任务超时');
    }
}
