<?php

namespace App\Services\Robot;

use App\Exceptions\LogicException;
use App\Models\RobotOrderJob;
use GuzzleHttp\Exception\GuzzleException;

class RobotOrderJobService
{
    /** @var RobotService $robotService */
    private $robotService;
    public function __construct()
    {
        $this->robotService = app('robotService');
    }

    /**
     * NEW
     * @param RobotOrderJob $orderJob
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function new(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'NEW',
            'JobId' => $orderJob->id,
            'JobDate' => $orderJob->created_at->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
            'SingleUnit' => $orderJob->single_unit,
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 循环接收到的 tasks 进行组装
        $orderJobData['JobTasks']['OrderJobTask'] = self::formatTaskData($orderJob);
        return $this->robotService->orderJob($orderJobData);
    }

    /**
     * NEWHOLD
     * @param RobotOrderJob $orderJob
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function newHold(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'NEWHOLD',
            'JobId' => $orderJob->id,
            'JobDate' => $orderJob->created_at->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
            'SingleUnit' => $orderJob->single_unit,
            'JobTasks' => [
                'OrderJobTask' => [
                    // 多个 OrderJobTask 根据传入的数据结构进行转换
                ]
            ],
        ];

        // 循环接收到的 tasks 进行组装
        $orderJobData['JobTasks']['OrderJobTask'] = self::formatTaskData($orderJob);
        return $this->robotService->orderJob($orderJobData);
    }

    /**
     * UPDATE
     * @param RobotOrderJob $orderJob
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function update(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'UPDATE',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
            'SingleUnit' => $orderJob->single_unit,
        ];

        return $this->robotService->orderJob($orderJobData);
    }

    /**
     * HOLD
     * @param RobotOrderJob $orderJob
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function hold(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'HOLD',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
        ];

        return $this->robotService->orderJob($orderJobData);
    }

    /**
     * HOLDRELEASE
     * @param RobotOrderJob $orderJob
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function holdRelease(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'HOLDRELEASE',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
        ];

        return $this->robotService->orderJob($orderJobData);
    }

    public function cancel(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'CANCEL',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
        ];

        return $this->robotService->orderJob($orderJobData);
    }

    public function dupTote(RobotOrderJob $orderJob): array
    {
        $orderJobData = [
            'EventType' => 'DUPTOTE',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobPriority' => $orderJob->job_priority,
            'JobPriorityGroup' => $orderJob->job_priority_group,
            'RequestId' => '', // 在 robotService 中生成并替换
            'SingleUnit' => $orderJob->single_unit,
        ];

        return $this->robotService->orderJob($orderJobData);
    }

    private static function formatTaskData(RobotOrderJob $orderJob): array
    {
        $orderJobTasks = [];
        foreach ($orderJob->tasks as $orderJobTask) {
            $orderJobTasks[] = [
                'JobTaskId' => $orderJobTask->id,
                'OrderId' => $orderJobTask->order_sn,
                'OrderLineId' => $orderJobTask->order_line_id,
                'OrderTaskId' => $orderJobTask->order_task_id,
                'CustOwner' => $orderJobTask->cust_owner, // 固定值 zipto
                'SiteId' => $orderJobTask->site_id,
                'TaskType' => $orderJobTask->task_type,
                // 'TaskSequence' => '',
                // 'TaskSubSequence' => '',
                // 'TaskTravelPriority' => '',
                'TaskLocation' => $orderJobTask->task_location,
                // 'TaskZone' => '',
                // 'TaskWorkArea' => '',
                'TaskQty' => $orderJobTask->task_qty,
                'ItemNo' => $orderJobTask->item_no,
                'ItemUPC' => $orderJobTask->item_upc,
                'ItemDesc' => $orderJobTask->item_desc,
                // 'ItemStyle' => '',
                // 'ItemColor' => '',
                // 'ItemSize' => '',
                'ItemLength' => $orderJobTask->item_length,
                'ItemWidth' => $orderJobTask->item_width,
                'ItemHeight' => $orderJobTask->item_height,
                'ItemWeight' => $orderJobTask->item_weight,
                'ItemImageUrl' => $orderJobTask->item_image_url,
            ];
        }
        return $orderJobTasks;
    }
}
