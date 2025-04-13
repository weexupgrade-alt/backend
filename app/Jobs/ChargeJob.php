<?php

namespace App\Jobs;

use App\Helper;
use App\Services\Business\Charge\IChargeable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ChargeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 1;

    protected $chargeable;

    protected array|null $batchUuidAndUsers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(IChargeable $chargeable, array|null $batchUuidAndUsers = null)
    {
        $this->chargeable = $chargeable;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog('charging_queue', '[Handle] OrderId: ' . $this->chargeable->getOrderId());
        if ($this->chargeable->state != "charging") {
            Helper::WriteLog('charging_queue', '[Handle] OrderId: Rollback ' . $this->chargeable->state);
            return;
        }
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }
        $this->chargeable->runCharge();
    }

    public function failed($exception)
    {
        if (!($exception instanceof \Exception)) {
            Helper::WriteLog('charging_queue', "[Not Exception]" . get_class($exception));
        }
        Helper::WriteLog('charging_queue', $exception->getMessage());
        $this->chargeable->revertCharge($exception->getMessage());
    }
}
