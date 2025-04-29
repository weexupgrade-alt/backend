<?php

namespace App\Services\External\Robot;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use GuzzleHttp\Exception\GuzzleException;

class RobotPutawayService
{
    protected function formRequestTaskData(RobotPutawayJobTask $task, string $eventType): array
    {
        return [
            'JobTaskId' => $task->id,
            'EventAction' => $eventType,
            'InnerLicensePlate' => $task->inner_license_plate,
            'OrderId' => $task->order_sn,
            'OrderLineId' => $task->order_line_id,
            'OrderTaskId' => $task->order_task_id,
            'OrderType' => $task->orderable_type,
            'CustOwner' => $task->cust_owner,
            'SiteId' => $task->site_id,
            'TaskType' => $task->task_type,
            'TaskLocation' => $task->task_location,
            'TaskZone' => $task->task_zone,
            'TaskWorkArea' => $task->task_work_area,
            'TaskQty' => $task->task_qty,
            'ItemNo' => $task->item_no,
            'ItemUPC' => $task->item_upc,
            'ItemDesc' => $task->item_desc,
            'ItemStyle' => $task->item_style,
            'ItemColor' => $task->item_color,
            'ItemSize' => $task->item_size,
            'ItemLength' => $task->item_length,
            'ItemWidth' => $task->item_width,
            'ItemHeight' => $task->item_height,
            'ItemWeight' => $task->item_weight,
            'ItemImageUrl' => $task->item_image_url,
            'LotNo' => $task->lot_no,
            'SerialNo' => $task->serial_no,
            'Custom1' => starts_with($task->custom_1, 'T') ? '1' : substr($task->custom_1, -1), // 料箱编号，最末位为料箱位置;
        ];
    }
    protected function formReqeustJobData(RobotPutawayJob $job, string $eventType): array
    {
        return [
            'EventType' => $eventType,
            'LicensePlate' => $job->license_plate,
            'RequestId' => RobotService::createRequestId(),
            'JobId' => $job->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
        ];
    }

    public function newEvent(RobotPutawayJob $job): string
    {
        $putawayData = $this->formReqeustJobData($job, 'NEW');
        $putawayData['JobPriority'] = $job->job_priority;
        $tasks = $job->tasks();
        if ($tasks->count() < 1) {
            throw new LogicException(Helper::trans('robot-putaway.new-event.no-subtasks-found'));
        }
        $tasks->each(function ($task) use (&$putawayData) {
            $putawayData['JobTasks']['PutawayJobTask'][] = $this->formRequestTaskData($task, 'NEW');
        });
        return RobotService::createEventLog($putawayData, 'putawayJob');
    }

    public function updateEvent(RobotPutawayJobTask $task): string
    {
        $putawayData = $this->formReqeustJobData($task->job, 'UPDATE');
        $putawayData['JobPriority'] = $task->job->job_priority;
        $putawayData['JobTasks']['PutawayJobTask'][] = $this->formRequestTaskData($task, 'UPDATE');
        return RobotService::createEventLog($putawayData, 'putawayJob');
    }

    public function cancelEvent(RobotPutawayJob $job): string
    {
        $putawayData = $this->formReqeustJobData($job, 'CANCEL');
        return RobotService::createEventLog($putawayData, 'putawayJob');
    }

    public function rejectEvent(RobotPutawayJob $job, string $reason): string
    {
        $putawayData = $this->formReqeustJobData($job, 'REJECT');
        $putawayData['EventInfo'] = $reason;
        return RobotService::createEventLog($putawayData, 'putawayJob');
    }

    /**
     * sendToRobot
     * @param RobotEventLog $robotEventLog
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public static function sendToRobot(RobotEventLog $robotEventLog): array
    {
        return app('robotService')->putawayJob($robotEventLog->meta);
    }
}
