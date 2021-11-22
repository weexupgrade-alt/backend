<?php

namespace App\Console\Commands;

use App\CommodityWarehouse;
use App\Helper;
use App\OutboundOrder;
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
     * 获取当前已经缓存的个数
     */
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
     * 读取到最新库存有变动的产品
     */
    public function getLatestCommodity(){

        $latestTime = \Redis::get(CommodityWarehouse::CACHE_STOCK_LATEST_TIME);

        if (!$latestTime) {
            return [];
        }
        //union查询流通区和密集区数量
        $rakes =  \DB::table('warehouse_storage_rakes')->select("commodity_id")->where('updated_at','>=', $latestTime);
        $query =  \DB::table('warehouse_storage_stacks')->select("commodity_id")->where('updated_at','>=', $latestTime)->union($rakes);
        $latestCommodity = $query->get();
        if (count($latestCommodity) == 0){
            return [];
        }
        return $latestCommodity->filter(function ($v, $k){
            //看到数据库有一些 commodity_id 是null,过滤掉
            if ($v == null || $v->commodity_id == null){
                return false;
            }
            return $v->commodity_id > 0;
        })->pluck('commodity_id')->toArray();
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

        $latestCommodity = $this->getLatestCommodity();

        $queryCommodity = CommodityWarehouse::query()->skip($currentSkipPos)->take($cacheTake);
        if (count($latestCommodity) > 0){
            $inString = implode(",", $latestCommodity);
            $queryCommodity = $queryCommodity->orderByRaw("id in ({$inString})");  //优先取库存有变动的商品
        }
        $commodities = $queryCommodity->get();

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

            Helper::WriteLog('cache_commodity_stock_count', CommodityWarehouse::CACHE_STOCK_COUNT_NAME . "-{$commodity->warehouse_id}, {$commodity->commodity_id}, {$stockCount}, {$usageCount}");
        }

        \Redis::set(CommodityWarehouse::CACHE_STOCK_COUNT_SKIP_NAME, ($currentSkipPos + $cacheTake));
        \Redis::set(CommodityWarehouse::CACHE_STOCK_LATEST_TIME, date("Y-m-d H:i:s"));
    }
}
