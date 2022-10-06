<?php

namespace App\Console\Commands\Inventory;

use App\CommodityWarehouse;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Lock\LockDefine;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ScanOldSortingCount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:ScanOldSortingCount';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '';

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
        $states = [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_UNCHARGED,
        ];

        $warehouseIds = Warehouse::pluck('id');
        $statistics = [];
        foreach ($warehouseIds as $wId) {
            $statistics[$wId] = ['sumByOrder'=>0, 'sumBySorting'=>0];
            $orderIds = OutboundOrder::query()
                ->whereIn('state', $states)
                ->where('warehouse_id', $wId)
                ->pluck('id');

            $sumByOrders = OrderItem::selectRaw('commodity_id, sum(count) as count')
                ->where('orderable_type', 'App\OutboundOrder')
                ->whereIn('orderable_id', $orderIds)
                ->groupBy('commodity_id')
                ->get()->keyBy('commodity_id')->toArray();

            $sumBySortings = CommodityWarehouse::selectRaw('commodity_id, sorting_count')
                ->where('warehouse_id', $wId)
                ->get()->keyBy('commodity_id')->toArray();

            foreach ($sumByOrders as $commodityId => $_sumByOrder) {
                $statistics[$wId]['sumByOrder'] ++ ;
                $_msgBase = 'warehouse='.$wId.' | commodity='.$commodityId.' | ';
                if (isset($sumBySortings[$commodityId])) {
                    if ($_sumByOrder['count'] !== $sumBySortings[$commodityId]['sorting_count']) {
                        $_msg = 'NOT EQUAL: '.$_msgBase.'orderCount='.$_sumByOrder['count'].' | sortingCount='.$sumBySortings[$commodityId]['sorting_count'];
                        Helper::writeLog($log, $_msg);
                        $this->line($_msg);
                    }
                }else {
                    if ($_sumByOrder['count'] > 0) {
                        $_msg = 'NOT EQUAL: '.$_msgBase.'orderCount='.$_sumByOrder['count'].' | sortingCount=NULL';
                        Helper::writeLog($log, $_msg);
                        $this->line($_msg);
                    }
                }

                //对过了，就unset掉$sumBySortings
                unset($sumBySortings[$commodityId]);
            }

            foreach ($sumBySortings  as $commodityId => $_sumBySorting) {
                $statistics[$wId]['sumBySorting'] ++ ;
                $_msgBase = 'warehouse='.$wId.' | commodity='.$commodityId.' | ';
                if ($_sumBySorting['sorting_count'] != 0) {
                    $_msg = 'NOT EQUAL: '.$_msgBase.'orderCount=NULL | sortingCount='.$_sumBySorting['sorting_count'];
                    Helper::writeLog($log, $_msg);
                    $this->line($_msg);
                }
            }
        }

        Helper::writeLog($log, __CLASS__.' END :'.json_encode($statistics));
    }
 }
