<?php

namespace App\Console\Commands\Manuals\Inventory;

use App\CommodityWarehouse;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Console\Command;

class UpdateOldSortingCount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:inventory:update-old-sorting-count {--save=0} {--warehouse=0}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '历史处理：把小包的sorting count更新成和实际订单占用数一样, 并更新分拣后订单的sufficiency';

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
        $this->line('START. toSave=' . $toSave . ' warehouse=' . $specWarehouse);

        $states = [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_UNCHARGED,
        ];

        if ($specWarehouse) {
            $warehouseIds = [$specWarehouse];
        } else {
            $warehouseIds = Warehouse::pluck('id');
        }

        $statistics = [];
        foreach ($warehouseIds as $wId) {
            $statistics[$wId] = ['sumByOrder' => 0, 'sumBySorting' => 0, 'savedByOrder' => 0, 'savedBySorting' => 0, 'updateOrder' => 0];
            $orderIds = OutboundOrder::query()
                ->whereIn('state', $states)
                ->where('warehouse_id', $wId)
                ->where('order_type', 'outbound_order')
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
                $_msgBase = 'warehouse=' . $wId . ' | commodity=' . $commodityId . ' | ';
                if (isset($sumBySortings[$commodityId])) {
                    if ($_sumByOrder['count'] !== $sumBySortings[$commodityId]['sorting_count']) {
                        $_msg = 'NOT EQUAL: ' . $_msgBase . 'orderCount=' . $_sumByOrder['count'] . ' | sortingCount=' . $sumBySortings[$commodityId]['sorting_count'];
                        Helper::writeLog($log, $_msg);
                        $this->line($_msg);
                        if ($toSave) {
                            $statistics[$wId]['savedByOrder'] ++ ;
                            $c = CommodityWarehouse::query()
                                ->where('commodity_id', $commodityId)
                                ->where('warehouse_id', $wId)
                                ->first();
                            $c->sorting_count = $_sumByOrder['count'];
                            $c->save();
                            Helper::writeLog($log, 'SAVED' . json_encode($c->toArray()));
                        }
                    }
                } else {
                    $_msg = 'LACK OF CommodityWarehouse | cid=' . $commodityId;
                    Helper::writeLog($log, $_msg);
                    $this->line($_msg);
                    continue;
                }

                //对过了，就unset掉$sumBySortings
                unset($sumBySortings[$commodityId]);
            }

            foreach ($sumBySortings as $commodityId => $_sumBySorting) {
                $statistics[$wId]['sumBySorting'] ++ ;
                $_msgBase = 'warehouse=' . $wId . ' | commodity=' . $commodityId . ' | ';
                if ($_sumBySorting['sorting_count'] != 0) {
                    $_msg = 'NOT EQUAL: ' . $_msgBase . 'orderCount=NULL | sortingCount=' . $_sumBySorting['sorting_count'];
                    Helper::writeLog($log, $_msg);
                    $this->line($_msg);
                    if ($toSave) {
                        $statistics[$wId]['savedBySorting'] ++ ;
                        $c = CommodityWarehouse::query()
                            ->where('commodity_id', $commodityId)
                            ->where('warehouse_id', $wId)
                            ->first();
                        $c->sorting_count = 0;
                        $c->save();
                        Helper::writeLog($log, 'SAVED' . json_encode($c->toArray()));
                    }
                }
            }

            foreach ($orderIds as $_orderId) {
                if ($toSave) {
                    $_order = OutboundOrder::findOrFail($_orderId);
                    if ($_order->order_type !== 'outbound_order') {
                        $_msg = 'SKIPPED ORDER FOR TYPE:' . $_order->id . ' |' . $_order->order_type;
                        $this->line($_msg);
                        Helper::writeLog($log, $_msg);
                        continue;
                    }
                    $statistics[$wId]['updateOrder'] ++ ;
                    $_order->stock_sufficiency = true;
                    $_order->save();
                    $_msg = 'SAVED ORDER TO SUFFICIENCY:' . $_order->id;
                    $this->line($_msg);
                    Helper::writeLog($log, $_msg);
                }
            }
        }

        Helper::writeLog($log, __CLASS__ . ' END :' . json_encode($statistics));
    }
}
