<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;

class ExportCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:commodity-storage {--warehouseid=0} {--userid=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出小包产品所有库存';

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
        $commodities = \App\Commodity::orderBy('id', 'asc')->get();
        foreach ($commodities as $commodity) {
            $barcode = $commodity->barCode;
            $sku = $commodity->SKU;
            $userId = $commodity->user_id;
            $declareChineseName = $commodity->declareChineseName;
            $declareEnglishName = $commodity->declareEnglishName;

            $rack = $commodity->rackByWarehouse(1);
            $rackCount = $rack ? $rack->count : 0;
            $rackContainer = $rack->container_id ?? '无';
            $stack = $commodity->stackByWarehouse(1);
            $stackCount = $stack ? $stack->count : 0;
            $stackContainer = $stack->container_id ?? '无';

            $sortingCount = $commodity->sortingCountByWarehouse(1);

            $inStockCount = $rackCount + $stackCount;
            $needCount = \App\OrderItem::where('commodity_id', $commodity->id)
                ->whereHasMorph('orderable', [\App\OutboundOrder::class], function ($q) {
                    return $q->where('state', 'waiting_for_sort')->where('warehouse_id', 1);
                })
                ->sum('count');
            $outOfStockCount = $inStockCount - $needCount;
            if ($outOfStockCount < 0) {
                $outOfStockCount = -$outOfStockCount;
            }
            $outOfStockCount = 0;

            $res = [];
            $list = [$barcode, $sku, $userId, $declareChineseName, $declareEnglishName, $inStockCount, $sortingCount, $outOfStockCount, $rackCount, $rackContainer, $stackCount, $stackContainer];
            foreach ($list as $v) {
                $res[] = str_replace([" ", "　", "\t", "\n", "\r", ","], [" ", " ", " ", " ", " ", " "], $v);
            }
            $this->line(implode(",", $res));
        }
    }
}
