<?php

namespace App\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Helper;
use App\LockableOrder;
use App\Services\Global\SysLock\LockDefine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class CheckingOrderInventoryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected $order;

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


    protected array|null $batchUuidAndUsers;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($order, array|null $batchUuidAndUsers = null)
    {
        $this->order = $order;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     * @throws
     * @return void
     */
    public function handle()
    {

        Helper::WriteLog('inventory', json_encode($this->order));

        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        if (!$this->order || $this->order->state !== LockableOrder::STATE_ACCOUNTING_INVENTORY) {
            return;
        }
        Helper::WriteLog('inventory', __CLASS__ . ' Start: ' . $this->order->id);

        $order = $this->order;
        if ($order->isBulkOrder()) {
            $order = BulkOutboundOrder::findOrFail($order->id);
        }
        Cache::lock(LockDefine::invOrderChecking($this->order->id), 50)->get(function () use ($order) {
            Helper::WriteLog('inventory', __CLASS__ . ' cache_key: ' . LockDefine::invOrderChecking($this->order->id) . '-startedAt:' . \microtime());
            \DB::transaction(function () use ($order) {
                $order->runEvent('accounting_inventory');
            });
            Helper::WriteLog('inventory', __CLASS__ . ' cache_key: ' . LockDefine::invOrderChecking($this->order->id) . '-endedAt:' . \microtime());
        });
    }
}
