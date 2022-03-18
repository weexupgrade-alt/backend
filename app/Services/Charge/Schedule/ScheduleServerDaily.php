<?php

namespace App\Services\Charge\Schedule;

use App\Models\ChargeSchedules;
use App\Services\Charge\Manager\ChargeManager;
use Illuminate\Support\Carbon;

abstract class ScheduleServerDaily extends ScheduleServer
{

    public static $scheduleType = ScheduleServer::SCHEDULE_TYPE_DAILY;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    /**
     * @param string $scheduleSymbol
     * @throws \Exception
     */
    protected static function validSymbolFormat(string $scheduleSymbol)
    {
        //TODO 要测试一下这个
        if (Carbon::parse($scheduleSymbol)->format('Y-m-d') !== $scheduleSymbol) {
            throw new \Exception('scheduleSymbol format failed.'.$scheduleSymbol);
        }
    }

    protected function planRunAt()
    {
        return Carbon::parse($this->scheduleSymbol . ' ' . static::$separateTimePoint);
    }

    protected function creatScheduleAttributes(ChargeSchedules $schedule)
    {
        $schedule->plan_run_at = $this->planRunAt()->toString();
        $schedule->current_period_start = $this->planRunAt()->addDay(-1);
        $schedule->current_period_end = $schedule->plan_run_at;
    }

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
