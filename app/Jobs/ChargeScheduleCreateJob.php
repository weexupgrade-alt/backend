<?php

namespace App\Jobs;

use App\ChargeSchedules;
use App\Helper;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use App\Services\Business\Notify\ChargeScheduleNotify;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ChargeScheduleCreateJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 60;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 2;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    //因为每次创建计划，都是一大批的，所以要考虑下，重试太快会不会造成后面的堵塞。（但是也要考虑最迟能到多迟，因为数据一直在变。)
    public $backoff = 120;

    protected $type;

    protected $chargeable;

    protected $scheduleSymbol;

    protected $requestDoCharge = false;

    protected array|null $batchUuidAndUsers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($type, $chargeable, $scheduleSymbol, $requestDoCharge = false, array|null $batchUuidAndUsers = null)
    {
        Helper::setPostgresTimeout(1000000);
        $this->type = $type;
        if (is_subclass_of($chargeable, Model::class)) {
            $this->chargeable = $chargeable->withoutRelations();
        } else {
            $this->chargeable = $chargeable;
        }
        $this->scheduleSymbol = $scheduleSymbol;
        $this->requestDoCharge = $requestDoCharge;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     * @throws
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog('charge_schedule', 'ChargeScheduleCreateJob start: ' . $this->scheduleSymbol . '|' . json_encode($this->chargeable->toArray()));
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        $toDoCharge = false;
        $schedule = ScheduleServer::getExistedSchedule($this->type, $this->chargeable, $this->scheduleSymbol);
        if (!$schedule) {
            ScheduleServer::makeNewSchedule($this->type, $this->chargeable, $this->scheduleSymbol);
            if ($this->requestDoCharge) {
                $toDoCharge = true;
            }
        } elseif ($this->requestDoCharge && ChargeSchedules::STATUS_PLANNED === $schedule->status) {
            $toDoCharge = true;
        }

        if ($toDoCharge) {
            //在新job里面扣费
            ChargeScheduleDoChargeJob::dispatch($this->type, $this->chargeable, $this->scheduleSymbol, $this->batchUuidAndUsers)
                ->onQueue('charge_schedule')
                ->delay(20);
        }
    }

    public function failed($exception)
    {
        $errMsg = __CLASS__ . ' ERROR: ' . $this->type . '|' . $this->scheduleSymbol . '|';
        if (is_object($this->chargeable) && isset($this->chargeable->id)) {
            $errMsg .= $this->chargeable->id . '|';
        }
        $errMsg .= Helper::exceptionMsg($exception);
        Helper::WriteLog('charge_schedule', $errMsg);
        ChargeScheduleNotify::sendError('生成单个计划失败：' . $errMsg, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
    }
}
