<?php

namespace App\Console\Commands\Fixtures;

use Illuminate\Console\Command;
use App\BulkStorageHistory;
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
        // 所有正在占用的储位，获取其最后ChargeDetail扣仓储费的时间
        // 写入最后扣费时间last_paid_at和下次扣费时间next_paid_at

        $storages = BulkStorageHistory::whereNull('released_at')->get();
        foreach($storages as $storage) {
            $detail = $storage->chargeDetails()->where('name', '仓储费')->orderBy('id', 'desc')->first();
            if ($detail) {
                $storage->last_paid_at = $detail->created_at;
                $storage->next_paid_at = Carbon::parse($detail->created_at)->startOfHour()->addDays(15);
                $this->line(json_encode([
                    'last_paid_at' => $storage->last_paid_at,
                    'next_paid_at' => $storage->next_paid_at,
                ]));
            }else{
                $storage->next_paid_at = Carbon::parse($detail->held_at)->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
                $this->line(json_encode([
                    'last_paid_at' => null,
                    'next_paid_at' => $storage->next_paid_at,
                ]));
            }

            if($this->option('save') == 1) {
                $storage->save();
            }
        }
    }
}
