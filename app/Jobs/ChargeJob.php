<?php

namespace App\Jobs;

use App\Helper;
use App\Services\Charge\IChargeable;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

class ChargeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 1;

    protected $chargeable;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(IChargeable $chargeable)
    {
        $this->chargeable = $chargeable;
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
