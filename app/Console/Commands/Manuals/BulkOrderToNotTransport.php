<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntryBox;
use App\Helper;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class BulkOrderToNotTransport extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'BulkOrderToNotTransport';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '特别小心使用：转运订单改成非转运订单';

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
     * @return void
     * @throws
     */
    public function handle()
    {
        /*$orders = [
            ['no'=>'B825342206220001', 'user_id'=>82534],
            ['no'=>'B825342207040001', 'user_id'=>82534],
            ['no'=>'B825342207140001', 'user_id'=>82534],
            ['no'=>'B825342207140002', 'user_id'=>82534],
            ['no'=>'B825342207140003', 'user_id'=>82534],
        ];*/
        $orders = [
            //['no'=>'B810012106040002', 'user_id'=>81001],
        ];
        Helper::writeLog('bulk_order_to_not_transport', 'START :'.json_encode($orders));

        foreach ($orders as $conf) {
            $order = BulkOutboundOrder::query()->where('orderId', $conf['no'])->first();
            if ($order->user_id !== $conf['user_id']) {
                throw new \Exception('uid not match.'.json_encode($conf));
            }
            if ($order->is_transport !== true) {
                throw new \Exception('not transport.'.json_encode($conf));
            }
            if ($order->state !== 'uncharged') {
                throw new \Exception('state not uncharged.'.json_encode($conf));
            }
            if ($order->type !== 'fba') {
            //if ($order->type_backup !== 'fba') {
                throw new \Exception('type not fba.'.json_encode($conf));
            }

            \DB::transaction(function () use ($order) {
                $boxIds = BulkWarehouseEntryBox::where('order_id', $order->id)->pluck('id');
                Helper::writeLog('bulk_order_to_not_transport', 'ENTRY BOXES RECORD :'.$order->id.'|'.json_encode($boxIds).'|'.json_encode($order->transport_meta));

                $boxes = BulkWarehouseEntryBox::where('order_id', $order->id)->get();
                foreach ($boxes as $box) {
                    $box->holdOrder(null);
                }

                $order->is_transport = false;
                $order->save();
            });
        }
    }

 }
