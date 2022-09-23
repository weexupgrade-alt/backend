<?php

namespace App\Console\Commands\Inventory;

use App\CommodityWarehouse;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AccountingOldWaitForSort extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:AccountingOldWaitForSort {--save=0} {--warehouse=0}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '历史处理：把所有的wait_for_sort状态的订单，都执行一遍核算库存的操作';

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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $log = 'adjust_sorting_count';
        $toSave = 1 == $this->option('save');
        $specWarehouse = 0 == $this->option('warehouse') ? null : $this->option('warehouse');
        $this->line('START. toSave='.$toSave. ' warehouse='.$specWarehouse);

        $states = [
            OutboundOrder::STATE_WAITING_FOR_SORT,
        ];

        if ($specWarehouse) {
            $warehouseIds = [$specWarehouse];
        }else {
            $warehouseIds = Warehouse::pluck('id');
        }

        $statistics = [];
        foreach ($warehouseIds as $wId) {
            $statistics[$wId] = ['orders'=>0];
            $orders = OutboundOrder::query()
                ->whereIn('state', $states)
                ->where('warehouse_id', $wId)
                ->whereNull('stock_sufficiency')
                ->where('order_type', 'outbound_order')
                ->orderBy('created_at', 'asc') // 对于历史订单，只能按创建时间代替确认时间
                ->get();

            foreach ($orders as $_order) {
                if ($toSave) {
                    \DB::transaction(function () use($_order) {
                        $_order->confirm_at = Carbon::parse($_order->created_at)->addSeconds(5) ; // 对于历史订单，只能按确认时间=创建时间+5秒
                        $_order->tryLockStockSufficiency();
                    });
                    $_msg = 'ACCOUNTING ORDER:'.$_order->id;
                    $this->line($_msg);
                    Helper::writeLog($log, $_msg);
                }
            }

            $sortings = OutboundOrder::query()
                ->where('state', OutboundOrder::STATE_SORTING)
                ->where('warehouse_id', $wId)
                ->whereNull('confirm_at');
            foreach ($sortings->get() as $_sortingOrder) {
                if ($toSave) {
                    $_sortingOrder->confirm_at = Carbon::parse($_sortingOrder->created_at)->addSeconds(5);
                    $_sortingOrder->save();
                }
                $this->line('SORTING ORDER confirm_at'.$_sortingOrder->confirm_at. ' created_at'.$_sortingOrder->created_at.' state='.$_sortingOrder->state);
            }
        }

        Helper::writeLog($log, __CLASS__.' END :'.json_encode($statistics));
    }
 }
