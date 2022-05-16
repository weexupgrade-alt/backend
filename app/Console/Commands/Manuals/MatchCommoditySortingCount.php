<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\CommodityWarehouse;
use App\OutboundOrder;

class MatchCommoditySortingCount extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:commodity-sorting-count
                            {--skip=0} {--limit=0} {--save=1} {--userid=0} {--commodityid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复一般产品的SortingCount与实际不符';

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
        $query = CommodityWarehouse::query()->where('sorting_count', '!=', 0);

        if ($this->option('userid') != 0) {
            $query = $query->whereHas('commodity', function ($q) {
                $q->where('user_id', $this->option('userid'));
            });
        }

        if ($this->option('commodityid') != 0) {
            $query = $query->where('commodity_id', $this->option('commodityid'));
        }

        if ($this->option('skip') != 0) {
            $query = $query->skip($this->option('skip'));
        }

        if ($this->option('limit') != 0) {
            $query = $query->take($this->option('limit'));
        }

        $commodities = $query->get();

        \DB::transaction(function () use ($commodities) {
            foreach ($commodities as $commodity) {
                $sortingCount = \DB::table('order_items')
                    ->join('outbound_orders', 'order_items.orderable_id', '=', 'outbound_orders.id')
                    ->whereNull('outbound_orders.deleted_at')
                    ->where('order_items.orderable_type', OutboundOrder::class)
                    ->whereIn('outbound_orders.state', [OutboundOrder::STATE_SORTING, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED])
                    //fix me: 商品表的 warehouse_id 已经废弃掉了，如果这个脚本还用到，那么下面的逻辑需要改 --@wuhuaji --2022-05-16
                    ->where('outbound_orders.warehouse_id', $commodity->warehouse_id)
                    ->where('order_items.commodity_id', $commodity->commodity_id)
                    ->sum('order_items.count');

                $commoditySortingCount = $commodity->sorting_count;
                if ($sortingCount == $commoditySortingCount) {
                    continue;
                }

                $this->line("-> 找到[{$commodity->id}]错误的SortingCount: {$commoditySortingCount}, 实际应为: {$sortingCount}");

                if ($this->option('save') == 1) {
                    CommodityWarehouse::where('id', $commodity->id)->update(['sorting_count' => $sortingCount]);
                    $this->line("-> 完成[{$commodity->id}]修复SortingCount: {$sortingCount}");
                }
            }
        });
    }
}
