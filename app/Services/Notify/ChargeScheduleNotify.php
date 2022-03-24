<?php

namespace App\Services\Notify;

class ChargeScheduleNotify extends NotifyServer
{

    protected static $title = '【扣费计划】';

    public static function jobsDone($type, $recordsCount, $jobCount)
    {
        $msg = $type.' | 该类扣费计划job分发完毕。计划应生成数:'.$recordsCount. ' | job分发数:'.$jobCount;
        if ($jobCount<$recordsCount) $msg .= ' | job失败数：'.($recordsCount-$jobCount);
        ChargeScheduleNotify::sendInfo($msg);
    }
}
