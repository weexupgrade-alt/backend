<?php

namespace App\Services\BackendTask;

use App\AdminUser;
use App\Jobs\Robot\RobotEventLogUpdateJob;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Services\Robot\RobotOrderJobService;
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

            $robotEventLog = RobotEventLog::query()
                ->where('id', $this->model->params['robotJobs'][$targetId])
                ->where('jobable_type', RobotOrderJob::class)
                ->where('originator', 'ZIPTO')
                ->first();

            if (!$robotEventLog) {
                throw new LogicException('未找到 robotEventLog：' . $this->model->params['robotJobs'][$targetId]);
            }

            $robotOrderJobService = new RobotOrderJobService();
            $robotOrderJobService->sendToRobot($robotEventLog);

            if (config('app.env') == 'testing') {
                return 1;
            }

            return 1;
            // for ($i = 0; $i < 10; $i++) {
            //     \sleep(1);

            //     $logQuery = RobotEventLog::query()
            //         ->where('jobable_type', RobotOrderJob::class)
            //         ->where('jobable_id', $targetId)
            //         ->where('originator', 'LOCUS')
            //         ->where('request_id', $robotEventLog->request_id);

            //     if ($logQuery->clone()->where('event_name', 'CANCELCOMPLETE')->exists()) {
            //         RobotEventLogUpdateJob::dispatch([
            //             'id'            => $robotEventLog->id,
            //             'update_datas'  => [
            //                 'event_result' => '作业取消完成',
            //             ],
            //         ]);
            //         return 1;
            //     }

            //     if ($logQuery->clone()->where('event_name', 'CANCELREJECT')->exists()) {
            //         RobotEventLogUpdateJob::dispatch([
            //             'id'            => $robotEventLog->id,
            //             'update_datas'  => [
            //                 'event_result' => '作业取消被拒绝',
            //             ],
            //         ]);
            //         throw new LogicException('作业取消被拒绝：' . $targetId);
            //     }
            // }
            // RobotEventLogUpdateJob::dispatch([
            //     'id'            => $robotEventLog->id,
            //     'update_datas'  => [
            //         'event_result' => '作业取消超时失败',
            //         'is_exception' => true,
            //         'exception_code' => RobotEventLog::EXCEPTION_TIME_OUT,
            //         'exception_reason' => '作业取消超时失败',
            //     ],
            // ]);
            // throw new LogicException("作业取消超时失败：" . $targetId);
        } catch (\Throwable $th) {
            throw new LogicException($th->getMessage());
        }
    }
}
