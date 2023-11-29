<?php

namespace App\Services\Robot;

use App\Exceptions\LogicException;
use App\Models\RobotEventLog;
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
     * sendToRobot
     * @param RobotEventLog $robotEventLog
     * @return array
     * @throws GuzzleException
     * @throws LogicException
     */
    public function sendToRobot(RobotEventLog $robotEventLog): array
    {
        return $this->robotService->orderJob($robotEventLog->meta);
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
}
