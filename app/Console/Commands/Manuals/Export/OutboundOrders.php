<?php

namespace App\Console\Commands\Manuals\Export;

use App\Services\ExcelWriter\OutboundOrderWriter;
use App\OrderAddress;
use App\OutboundOrder;
use Illuminate\Console\Command;

class OutboundOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:export:outbound-orders
                            {--skip=0} {--limit=0} {--step=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出一件代发订单';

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

        if ($this->option('step') == 1) {
            $fp = fopen(storage_path('TX.txt'), 'a');
            $count = 0;
            $addresses = OrderAddress::where("state", "TX")->orderBy("id", "asc")->skip($this->option('skip'))->take($this->option('limit'))->get();
            foreach ($addresses as $address) {
                $count++;
                $order = $address->order;
                if (!$order) {
                    continue;
                }
                if (!starts_with($order->orderId, "O") && !starts_with($order->orderId, "V")) {
                    continue;
                }

                $line = $order->orderId . "	" . $address->state . "	" . $address->city . "	" . str_replace(["\r", "\n"], '', $address->street1) . "	" . str_replace(["\r", "\n"], '', $address->street2) . "	" . $address->postal_code . "	" . $order->actual_weight . "	" . $order->shipping_channel_key;
                fwrite($fp, $line . "\n");
                $this->line($count . " -> " . str_replace("	", ", ", $line));
            }
            fclose($fp);
        }

        if ($this->option('step') == 2) {
            $orders = OutboundOrder::where("user_id", 81260)->where("created_at", ">=", "2020-04-01 00:00:00")->where("warehouse_id", "<=", 4)->get();
            (new OutboundOrderWriter($orders, '订单列表.csv'))->file();
        }
    }
}
