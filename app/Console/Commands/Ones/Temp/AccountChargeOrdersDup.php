<?php

namespace App\Console\Commands\Ones\Temp;

use App\AccountChargeOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AccountChargeOrdersDup extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:account_charge_order:dup {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理account_charge_orders表重复payment,payment_id数据';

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
     */
    public function handle()
    {
        $isSave = 1 == intval($this->option("save"));
        DB::transaction(function () use ($isSave) {
            $groupLists = AccountChargeOrder::query()
                ->selectRaw("payment,payment_id,count(*) as total")
                ->groupBy("payment", "payment_id")->havingRaw("count(*) > 1")->get();
            foreach ($groupLists as $val) {
                if ($val['total'] > 1) {
                    $dupList = AccountChargeOrder::query()->where([
                        'payment' => $val['payment'],
                        'payment_id' => $val['payment_id'],
                    ])->orderBy('id', 'desc')->get();
                    foreach ($dupList as $dupKey => $dupInfo) {
                        if (!$dupKey) {
                            continue;
                        }
                        $log = "id:" . $dupInfo->id . ",payment:" . $dupInfo->payment . ",payment_id:" . $dupInfo->payment_id;
                        $dupInfo->payment_id = $dupInfo->payment_id . "-dup" . $dupKey;
                        $log .= ",count:" . $val['total'] . "=>" . $dupInfo->payment_id;
                        if ($isSave) {
                            $dupInfo->save();
                            $log .= " save success";
                        }
                        echo $this->info($log);
                    }
                }
            }
        });
    }
}
