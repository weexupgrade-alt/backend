<?php

namespace App\Services\Business\BackendTask;

use App\AdminUser;
use App\Helper;
use App\Exceptions\LogicException;
use App\Jobs\Robot\RobotEventLogUpdateJob;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Services\External\Robot\RobotPutawayService;
use Illuminate\Database\Eloquent\Builder;

class BTaskRobotWarehouseEntryPutawayJobCancel extends BackendTaskService
{
    public const TYPE = 'robot_warehouse_entry_putaway_job_cancel';

    protected static $type = self::TYPE;

    protected static $targetType = RobotPutawayJob::class;

    protected static $userType = AdminUser::class;

    protected static $action = 'cancelJob';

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
        $eventId = $this->model->params['eventlogs'][$targetId];

        $event = RobotEventLog::findOrFail($eventId);
        RobotPutawayService::sendToRobot($event);

        try {
            //code...
            for ($i = 0; $i < self::$retryTimes; $i++) {
                sleep(self::$sleepTime);

                $logQuery = RobotEventLog::query()
                    ->where('jobable_type', RobotPutawayJob::class)
                    ->where('request_id', $event->request_id)
                    ->where('originator', 'LOCUS');

                if ($logQuery->clone()->where('event_name', 'CANCELCOMPLETE')->exists()) {
                    RobotEventLogUpdateJob::dispatch([
                        'id'            => $eventId,
                        'update_datas'  => [
                            'event_result' => Helper::trans('b-task-robot-warehouse-entry-putaway-job-cancel.do-job.cancel-success'),
                        ],
                    ]);
                    return 1;
                }
                if ($logQuery->clone()->where('event_name', 'CANCELREJECT')->exists()) {
                    throw new LogicException(Helper::trans('b-task-robot-warehouse-entry-putaway-job-cancel.do-job.cancel-rejected'));
                }
            }
            throw new LogicException(Helper::trans('b-task-robot-warehouse-entry-putaway-job-cancel.do-job.cancel-timeout'));
        } catch (\Exception $e) {
            RobotEventLogUpdateJob::dispatch([
                'id'            => $eventId,
                'update_datas'  => [
                    'event_result' => $e->getMessage(),
                ],
            ]);
            throw $e;
        }
    }
}
