<?php

namespace App\Console\Commands\Ones\Robot;

use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotToteType;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Console\Command;

class ClassifyWaitingForSortOutboundOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:classify-waiting-for-sort-outbound-orders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '指定仓库的等待分拣的订单划分发货区域脚本';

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
     * @return void
     */
    public function handle()
    {
        $warehouseId = 1; // 只有 IL1 启用机器人

        $orderQuery = OutboundOrder::where('state', OutboundOrder::STATE_WAITING_FOR_SORT)
                                ->where('warehouse_id', $warehouseId);

        foreach ($orderQuery->cursor() as $order) {
            if (!empty($order->sort_area)) {
                // 已设置的发货区域不再修改
                continue;
            }
            $areaRack = 0;
            $areaStack = 0;
            foreach ($order->items as $item) {
                // sku 为流通区发货的情况
                if ($item->commodity->getOutboundArea($order->warehouse_id) == Warehouse::AREA_RACK) {
                    // 统计发货区域为流通区
                    $areaRack++;
                } else {
                    // 统计发货区域为密集区
                    $areaStack++;
                }
            }

            // 流通区拣货
            if (0 != $areaRack && 0 == $areaStack) {
                $order->sort_area = OutboundOrder::SORT_AREA_RACK;
            // 密集区拣货
            } elseif (0 != $areaStack && 0 == $areaRack) {
                $order->sort_area = OutboundOrder::SORT_AREA_STACK;
            // 混合拣货
            } elseif (0 != $areaRack && 0 != $areaStack) {
                $order->sort_area = OutboundOrder::SORT_AREA_MIX;
            }
            $order->save();
        }
    }
}
