<?php

namespace App\Services\Notify;

class ChargeScheduleNotify extends NotifyServer
{

    protected static $title = '【扣费计划】';

    public static function jobsDone($type, $recordsCount, $jobCount)
    {
        $msg = $type.' | 该类扣费计划队列生成完毕。应生成数:'.$recordsCount. ' | 实际生成数:'.$jobCount;
        if ($jobCount<$recordsCount) $msg .= ' | job失败数：'.($recordsCount-$jobCount);
        ChargeScheduleNotify::sendInfo($msg);
    }
}
