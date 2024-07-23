<?php

namespace App\Console\Commands\Ones;

use App\AdminRole;
use App\Helper;
use App\OutboundOrder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * @package App\Console\Commands\Ones
 */
class ResetTimestampWithoutTimeZone extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:reset-timestamp-without-time-zone {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '将带时区的字段更新为不带时区的';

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
        $save = (int)$this->option('save');
        $orders = OutboundOrder::query()->where('robot_pick_failed_at', '<>', null)->get();
        $this->line('共有' . $orders->count() . '个订单需要修改');

        DB::transaction(function () use ($orders, $save) {
            if (1 == $save) {
                DB::statement('SET statement_timeout = 0;');
                DB::statement('ALTER TABLE outbound_orders ALTER robot_pick_failed_at TYPE timestamp;');
                DB::statement('ALTER TABLE bulk_outbound_orders ALTER robot_pick_failed_at TYPE timestamp;');
                DB::statement('ALTER TABLE app_code_logins ALTER used_at TYPE timestamp;');
                DB::statement('ALTER TABLE app_code_logins ALTER expired_at TYPE timestamp;');
            }
            foreach ($orders as $order) {
                $newTime = Carbon::parse($order->robot_pick_failed_at)->addHours(8);
                $output = 'reset-timestamp-without-time-zone:修改订单' . $order->id .  '机器人拣货失败时间:' . $order->robot_pick_failed_at . '为' . $newTime;
                $this->line($output);
                if (1 == $save) {
                    Helper::writeLog('debug', $output);
                    $order->robot_pick_failed_at = $newTime;
                    $order->save();
                }
            }
        });
    }
}
