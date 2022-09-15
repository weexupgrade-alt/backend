<?php

namespace App\Console\Commands\Inventory;

use App\CommodityWarehouse;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\ExcelWriter\Scan\ScanMountedVsSortingWriter;
use App\Services\ExcelWriter\ScanStorageCountDiffWriter;
use App\Services\Lock\LockDefine;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ScanMountedVsSorting extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:ScanMountedVsSorting';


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

        $warehouseIds = Warehouse::query()->orderBy('id', 'asc')->pluck('id');
        $statistics = [];
        $data = [];
        foreach ($warehouseIds as $wId) {
            $statistics[$wId] = 0;
            $orderIds = OutboundOrder::query()
                ->whereIn('state', $states)
                ->where('warehouse_id', $wId)
                ->pluck('id');

            $sumByOrders = OrderItem::selectRaw('commodity_id, sum(count) as count')
                ->where('orderable_type', 'App\OutboundOrder')
                ->whereIn('orderable_id', $orderIds)
                ->groupBy('commodity_id')
                ->get()->keyBy('commodity_id')->toArray();

            $sumByMounted = WarehousesStorageCommodity::selectRaw('commodity_id, sum(mounted_count) as mounted_count')
                ->where('warehouse_id', $wId)
                ->whereNull('released_at')
                ->where('mounted_count', '>', 0)
                ->groupBy('commodity_id')
                ->get()->keyBy('commodity_id')->toArray();

            foreach ($sumByOrders as $commodityId => $_sumByOrder) {
                //Helper::writeLog($log, $wId.'|'.json_encode($_sumByOrder));
                $statistics[$wId]++;
                $_msgBase = 'warehouse='.$wId.' | commodity='.$commodityId.' | ';
                if (isset($sumByMounted[$commodityId])) {
                    if ($_sumByOrder['count'] > $sumByMounted[$commodityId]['mounted_count']) {
                        $_msg = 'mounted count less than sorting: ' . $_msgBase . 'orderCount=' . $_sumByOrder['count'] . ' | mountedCount=' . $sumByMounted[$commodityId]['mounted_count'];
                        Helper::writeLog($log, $_msg);
                        $this->line($_msg);
                        $_sortingOrderIds = $this->sortingOrderIds($orderIds, $commodityId);
                        $data[] = [
                            'warehouse' => $wId,
                            'commodity' => $commodityId,
                            'mountedCount' => $sumByMounted[$commodityId]['mounted_count'],
                            'orderSortingCount' => $_sumByOrder['count'],
                            'orderIds' => $_sortingOrderIds,
                        ];
                    }
                } else {
                    $_msg = 'mounted count less than sorting: '.$_msgBase.'orderCount='.$_sumByOrder['count'].' | mountedCount=null';
                    Helper::writeLog($log, $_msg);
                    $this->line($_msg);
                    $_sortingOrderIds = $this->sortingOrderIds($orderIds, $commodityId);
                    $data[] = [
                        'warehouse' => $wId,
                        'commodity' => $commodityId,
                        'mountedCount' => null,
                        'orderSortingCount' => $_sumByOrder['count'],
                        'orderIds' => $_sortingOrderIds,
                    ];
                }
            }
        }
        Helper::writeLog($log, $data);

        $fileName = 'mounted_vs_sorting.csv';
        $o = new ScanMountedVsSortingWriter($data, $fileName);
        $o->file();

        Helper::writeLog($log, __CLASS__.' END :'.json_encode($statistics));
    }

    private function sortingOrderIds($orderIds, $commodityId) {
        return  OrderItem::select('orderable_id')
            ->where('orderable_type', 'App\OutboundOrder')
            ->whereIn('orderable_id', $orderIds)
            ->where('commodity_id', $commodityId)
            ->pluck('orderable_id');
    }
 }
