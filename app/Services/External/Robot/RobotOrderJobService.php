<?php

namespace App\Services\External\Robot;

use App\Exceptions\LogicException;
use App\Models\RobotEventLog;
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
}
