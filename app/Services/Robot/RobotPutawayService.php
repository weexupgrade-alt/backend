<?php

namespace App\Services\Robot;

use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use GuzzleHttp\Exception\GuzzleException;

class RobotPutawayService
{
    /** @var RobotService $robotService */
    private $robotService;
    public function __construct()
    {
        $this->robotService = app('robotService');
    }

    protected function formRequestTaskData(RobotPutawayJobTask $task, string $eventType): array
    {
        $data = [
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
        ];
        if (empty($data['InnerLicensePlate'])) {
            // 单个料箱格编码可能为空,为空时不传参
            unset($data['InnerLicensePlate']);
        }
        return $data;
    }
    protected function formReqeustJobData(RobotPutawayJob $job, string $eventType): array
    {
        return [
            'EventType' => $eventType,
            'LicensePlate' => $job->license_plate,
            'RequestId' => '', // 在 RobotService 中生成，提前定义以确保数据顺序不变
            'JobId' => $job->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
        ];
    }

    public function new(RobotPutawayJob $job): array
    {
        $putawayData = $this->formReqeustJobData($job, 'NEW');
        $putawayData['JobPriority'] = $job->job_priority;
        $tasks = $job->tasks();
        if ($tasks->count() < 1) {
            throw new LogicException('没有找到关联的子任务');
        }
        $tasks->each(function ($task) use (&$putawayData) {
            $putawayData['JobTasks'][] = ['PutawayJobTask' => $this->formRequestTaskData($task, 'NEW')];
        });
        return $this->robotService->putawayJob($putawayData);
    }

    public function update(RobotPutawayJobTask $task): array
    {
        $putawayData = $this->formReqeustJobData($task->job, 'UPDATE');
        $putawayData['JobPriority'] = $task->job->job_priority;
        $putawayData['JobTasks'] = [
            'PutawayJobTask' => [$this->formRequestTaskData($task, 'UPDATE')],
        ];
        return $this->robotService->putawayJob($putawayData);
    }

    public function cancel(RobotPutawayJob $job): array
    {
        $putawayData = $this->formReqeustJobData($job, 'CANCEL');
        return $this->robotService->putawayJob($putawayData);
    }

    /**
     *  拒绝
     * @param RobotPutawayJob $job
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function reject(RobotPutawayJob $job, string $reason): array
    {
        $putawayData = $this->formReqeustJobData($job, 'REJECT');
        $putawayData['EventInfo'] = $reason;
        return $this->robotService->putawayJob($putawayData);
    }
}
