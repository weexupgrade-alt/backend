<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Robot\RobotEventLogUpdateJob;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Services\External\Robot\RobotOrderJobService;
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
            $robotOrderJob = RobotOrderJob::query()->where('id', $targetId)->first();

            if (!$robotOrderJob) { /** @phpstan-ignore-line */
                throw new LogicException(Helper::trans('robot-order-job-held-release.not-found', ['targetId' => $targetId]));
            }

            $robotEventLog = RobotEventLog::query()
                ->where('id', $this->model->params['robotJobs'][$targetId])
                ->where('jobable_type', RobotOrderJob::class)
                ->where('originator', 'ZIPTO')
                ->first();

            if (!$robotEventLog) {
                throw new LogicException(Helper::trans('robot-order-job-held-release.robot-event-log-not-found', ['robotEventLogId' => $this->model->params['robotJobs'][$targetId]]));
            }

            $robotOrderJobService = new RobotOrderJobService();
            $robotOrderJobService->sendToRobot($robotEventLog);

            if (config('app.env') == 'testing') {
                return 1;
            }

            for ($i = 0; $i < 10; $i++) {
                \sleep(1);

                $logQuery = RobotEventLog::query()
                    ->where('jobable_type', RobotOrderJob::class)
                    ->where('jobable_id', $targetId)
                    ->where('originator', 'LOCUS')
                    ->where('request_id', $robotEventLog->request_id);

                if ($logQuery->clone()->where('event_name', 'HOLDRELEASECOMPLETE')->exists()) {
                    RobotEventLogUpdateJob::dispatch([
                        'id'            => $robotEventLog->id,
                        'update_datas'  => [
                            'event_result' => '作业释放暂停完成',
                        ],
                    ]);
                    return 1;
                }

                if ($logQuery->clone()->where('event_name', 'HOLDRELEASEREJECT')->exists()) {
                    RobotEventLogUpdateJob::dispatch([
                        'id'            => $robotEventLog->id,
                        'update_datas'  => [
                            'event_result' => '作业释放暂停被拒绝',
                        ],
                    ]);
                    throw new LogicException(Helper::trans('robot-order-job-held-release.hold-release-rejected', ['targetId' => $targetId]));
                }
            }
            RobotEventLogUpdateJob::dispatch([
                'id'            => $robotEventLog->id,
                'update_datas'  => [
                    'event_result' => '作业释放暂停超时失败',
                    'is_exception' => true,
                    'exception_code' => RobotEventLog::EXCEPTION_TIME_OUT,
                    'exception_reason' => '作业释放暂停超时失败',
                ],
            ]);
            throw new LogicException(Helper::trans('robot-order-job-held-release.hold-release-timeout', ['targetId' => $targetId]));
        } catch (\Throwable $th) {
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $th->getMessage()]));
        }
    }
}
