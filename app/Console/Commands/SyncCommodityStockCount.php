<?php

namespace App\Console\Commands;

use App\OutboundOrder;
use App\CommodityWarehouse;
use App\Helper;
use Carbon\Carbon;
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

    private function currentSkipPos()
    {
        $cacheSkipValue = \Redis::get(CommodityWarehouse::CACHE_STOCK_COUNT_SKIP_NAME);

        $maxCount = CommodityWarehouse::count();

        if (!$cacheSkipValue || $cacheSkipValue >= $maxCount) {
            \Redis::set(CommodityWarehouse::CACHE_STOCK_COUNT_SKIP_NAME, 0);
        }

        return \Redis::get(CommodityWarehouse::CACHE_STOCK_COUNT_SKIP_NAME);
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $cacheTake = 5000;
        $currentSkipPos = $this->currentSkipPos();

        $commodities = CommodityWarehouse::query()->skip($currentSkipPos)->take($cacheTake)->get();

        foreach ($commodities as $commodity) {
            $usageCount = \DB::table('order_items')
                ->join('outbound_orders', 'order_items.orderable_id', '=', 'outbound_orders.id')
                ->whereNull('outbound_orders.deleted_at')
                ->where('order_items.orderable_type', OutboundOrder::class)
                ->where('outbound_orders.state', '!=', OutboundOrder::STATE_FINISHED)
                ->where('outbound_orders.warehouse_id', $commodity->warehouse_id)
                ->where('order_items.commodity_id', $commodity->commodity_id)
                ->sum('order_items.count');

            if (!$commodity->commodity) continue;

            $stockCount = $commodity->commodity->totalCountByWarehouse($commodity->warehouse_id) - $usageCount;
            Redis::hset(CommodityWarehouse::CACHE_STOCK_COUNT_NAME . '-' . $commodity->warehouse_id, $commodity->commodity_id, $stockCount);

            Helper::custom_logs('cache_commodity_stock_count', CommodityWarehouse::CACHE_STOCK_COUNT_NAME . "-{$commodity->warehouse_id}, {$commodity->commodity_id}, {$stockCount}, {$usageCount}");
        }

        \Redis::set(CommodityWarehouse::CACHE_STOCK_COUNT_SKIP_NAME, ($currentSkipPos + $cacheTake));
    }
}
