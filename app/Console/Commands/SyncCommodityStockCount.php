<?php

namespace App\Console\Commands;

use App\CommodityWarehouse;
use App\Helper;
use App\Commodity;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class SyncCommodityStockCount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sync:cache-commodity-stock-count';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步所有小包当前的库存数';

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
        $warehouse_ids = Warehouse::all()->pluck("id");
        Commodity::where("deleted_at", null)->chunk(1000, function ($items) use ($warehouse_ids) {
            $ids = $items->pluck("id");
            $usages = \DB::table('order_items')
                ->join('outbound_orders', 'order_items.orderable_id', '=', 'outbound_orders.id')
                ->whereNull('outbound_orders.deleted_at')
                ->where('order_items.orderable_type', OutboundOrder::class)
                ->where('outbound_orders.state', '!=', OutboundOrder::STATE_FINISHED)
                ->whereIn('order_items.commodity_id', $ids)
                ->select(\DB::raw("commodity_id,warehouse_id,sum(count) as sum"))
                ->groupBy('commodity_id', 'warehouse_id')
                ->get()->mapWithKeys(function ($item) {
                    return [$item->commodity_id . "_" . $item->warehouse_id => $item->sum];
                });

            $stacks = WarehouseStorageStack::whereIn('commodity_id', $ids)->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id . "_" . $item->warehouse_id => $item->count];
            });
            $racks = WarehouseStorageRake::whereIn('commodity_id', $ids)->get()->mapWithKeys(function ($item) {
                return [$item->commodity_id . "_" . $item->warehouse_id => $item->count];
            });

            foreach ($ids as $commodity_id) {
                foreach ($warehouse_ids as $warehouse_id) {
                    $key = $commodity_id . "_" . $warehouse_id;

                    $stack_count = isset($stacks[$key]) && $stacks[$key] > 0 ? $stacks[$key] : 0;
                    $rack_count = isset($racks[$key]) && $racks[$key] > 0 ? $racks[$key] : 0;
                    $usage_count = isset($usages[$key]) && $usages[$key] > 0 ? $usages[$key] : 0;

                    $stockCount = $stack_count + $rack_count - $usage_count;

                    Redis::hset(CommodityWarehouse::CACHE_STOCK_COUNT_NAME . '-' . $warehouse_id, $commodity_id, $stockCount);

                    // TODO 日志量过于巨大，待优化
                    // Helper::WriteLog('cache_commodity_stock_count', CommodityWarehouse::CACHE_STOCK_COUNT_NAME . "-{$warehouse_id}, {$commodity_id}, {$stockCount}, {$usage_count}");
                }
            }
        });
    }
}
