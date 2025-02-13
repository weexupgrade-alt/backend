<?php

namespace App\Jobs\Charge;

use App\InboundOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Services\Charge\Manager\ChargeManager;

class CompareChargeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $chargeable;

    /**
     * Create a new job instance.
     *
     * @param $chargeable
     * @return void
     */
    public function __construct($chargeable)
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
        if (!$this->chargeable) {
            return 0;
        }
        if (get_class($this->chargeable) == InboundOrder::class) {
            $this->chargeable->setChargeType(InboundOrder::CHARGE_UNLOADING);
        }
        /** @param ChargeManager $manager */
        $manager = $this->chargeable->getChargeManager();
        $manager->comparePriceTables();
        return 0;
    }
}
