<?php

namespace App\Services\Business\Notify;

use App\Services\Internal\Notify\Feishu;

class ChargeScheduleNotify extends NotifyServer
{
    protected static $title = '【扣费计划】';

    public static function jobsDone($type, $recordsCount, $jobCount, $existedScheCount = null)
    {
        $msg = $type . ' | 该类job分发完毕。计划应生成数:' . $recordsCount;
        if ($existedScheCount && $existedScheCount > 0) {
            $msg .= ' | 计划已存在数：' . $existedScheCount;
        }
        $msg .= "\n 本次job分发数:" . $jobCount;
        $level = Feishu::LEVEL_INFO;
        if ($jobCount < $recordsCount) {
            $level = Feishu::LEVEL_CRITICAL;
            $msg .= ' | job失败(or跳过)数：' . ($recordsCount - $jobCount);
        }
        ChargeScheduleNotify::sendInfo($msg, [
            Feishu::TAG_CHARGE
        ], $level);
    }
}
