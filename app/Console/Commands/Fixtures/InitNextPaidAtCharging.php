<?php

namespace App\Console\Commands\Fixtures;

use App\Exceptions\InventoryException;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\BulkStorageHistory;
use App\UserBill;
use App\Helper;
use Carbon\Carbon;

class InitNextPaidAtCharging extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:next-paid-at-charging {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '初始化预扣费列表';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // 所有正在占用的储位，获取其最后ChargeDetail扣仓储费的时间和最后产生账单的时间；
        // 两者中较晚的为最后扣费时间last_paid_at；
        // 写入最后扣费时间last_paid_at和下次扣费时间next_paid_at

        try {
            $storages = BulkStorageHistory::whereNull('released_at')->whereNull('next_paid_at')->get();
            foreach ($storages as $storage) {
                $container = $storage->container;
                if ($container->storageBoxes->isEmpty()) {
                    $container->tryRelease();
                }

                $detail = $storage->chargeDetails()
                    ->where('created_at', '>=', $storage->held_at) // ChargeDetail创建时间要在储位占用时间之后
                    ->where('user_id', $storage->user_id) // ChargeDetail付费用户必须和占用储位的用户相同
                    ->where('name', '仓储费')
                    ->orderBy('id', 'desc')
                    ->first();
                if (!$detail) {
                    $detailCreated = Carbon::parse('1999-01-01 00:00:00');
                } else {
                    $detailCreated = Carbon::parse($detail->created_at);
                }

                $bill = UserBill::where('user_id', $storage->user_id)
                    ->where('created_at', '>=', $storage->held_at)
                    ->where('remark', 'like', "储位{$storage->container->container_id}%")
                    ->orderBy('id', 'desc')
                    ->first();
                if (!$bill) {
                    $billCreated = Carbon::parse('1999-01-01 00:00:00');
                } else {
                    $billCreated = Carbon::parse($bill->created_at);
                }

                if ($detailCreated->isAfter($billCreated)) {
                    $lastPaidAt = $detailCreated;
                    $nextPaidAt = Carbon::parse($detailCreated)->startOfHour()->addDays(15);
                    $this->line('Detail found...' . $storage->id);
                } elseif ($detailCreated->isBefore($billCreated)) {
                    $lastPaidAt = $billCreated;
                    $nextPaidAt = Carbon::parse($billCreated)->startOfHour()->addDays(15);
                    $this->line('Bill found...' . $storage->id);
                } else {
                    $lastPaidAt = null;
                    $nextPaidAt = $storage->held_at->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
                    $this->line('Detail and bill not found...' . $storage->id);
                }

                $storage->last_paid_at = $lastPaidAt;
                $storage->next_paid_at = $nextPaidAt;

                $this->line(json_encode([
                    'user_id' => $storage->user_id,
                    'last_paid_at' => $storage->last_paid_at,
                    'next_paid_at' => $storage->next_paid_at,
                ]));

                if ($this->option('save') == 1) {
                    Helper::WriteLog('bulk-storage-charge-15days', 'Init Next Paid --> ' . json_encode($storage));
                    $storage->save();
                }
            }
        } finally {
            AppServiceProvider::appBusinessEnd();
        }
    }
}
