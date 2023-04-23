<?php

namespace App\Jobs\Inventory;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Lock\LockDefine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;

class CheckingOrderInventoryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $orderId;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 1;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 60;

    /**
     * The number of seconds to wait before retrying the job.
     *
     * @var int
     */
    public $backoff = 90;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($orderId)
    {
        $this->orderId = $orderId;
    }

    /**
     * Execute the job.
     * @throws
     * @return void
     */
    public function handle()
    {
        Helper::WriteLog('inventory', __CLASS__ . ' Start: ' . $this->orderId);
        $order = OutboundOrder::find($this->orderId);
        if (!$order || $order->state !== OutboundOrder::STATE_ACCOUNTING_INVENTORY) {
            return;
        }

        Cache::lock(LockDefine::invOrderChecking($order->id), 50)->get(function () use ($order) {
            \DB::transaction(function () use ($order) {
                $order->runEvent('accounting_inventory');
            });
        });
    }
}
