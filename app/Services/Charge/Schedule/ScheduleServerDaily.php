<?php

namespace App\Services\Charge\Schedule;

use App\Services\Charge\Manager\ChargeManager;
use Illuminate\Support\Carbon;

abstract class ScheduleServerDaily extends ScheduleServer
{

    public static $scheduleType = ScheduleServer::SCHEDULE_TYPE_DAILY;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    /*public static function decideScheduleSymbolByRunAt($runAt)
    {
        //现在是乱写的。
        $carbonRunAt = Carbon::make($runAt);
        if (!$carbonRunAt) throw new \Exception('carbon failed:'.$runAt);
        $timePoint = static::$separateTimePoint;
        if($runAt < $timePoint) {
            $scheduleSymbol = $carbonRunAt->minusDate();
        }else {
            $scheduleSymbol = $carbonRunAt->date();
        }
        return $scheduleSymbol;
    }*/

}
