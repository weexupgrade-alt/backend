<?php

namespace App\Console\Commands\Fixtures;

use App\User;
use App\OutboundOrder;
use Illuminate\Console\Command;

class FixUserERPMabangToNormal extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fix:user-erp-mabang-to-normal';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '用户关联的ERP不再只能用马帮';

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
        // $users = User::whereRaw("erp_account_id is not null or erp_access_token is not null")->get();
        // foreach($users as $user) {
        //     $user->erp_name = 'mabang';
        //     $user->save();
        // }
        $orders = OutboundOrder::where('state', OutboundOrder::STATE_FINISHED)->where('created_at', '>=', '2020-01-01 00:00:00')->where('shipping_channel_key', 'FedEx')->get();
        foreach ($orders as $order) {
            $shipto = $order->shipTo;
            $this->line("" .
                $order->orderId . "," .
                $order->tracking_no . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->country)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->state)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->city)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->street1)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->street2)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->street3)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->postal_code)) . "," .
                str_replace([PHP_EOL, ','], ' ', trim($shipto->contact_name)) . "," .
                trim(($order->actual_length ? $order->actual_length : $order->length)) . "," .
                trim(($order->actual_width ? $order->actual_width : $order->width)) . "," .
                trim(($order->actual_height ? $order->actual_height : $order->height)) . "," .
                trim(($order->actual_weight ? $order->actual_weight : $order->weight)) . "," .
                $order->created_at);
        }
    }
}
