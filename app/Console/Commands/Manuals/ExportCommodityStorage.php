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
    protected $signature = 'export:commodity-storage {--warehouseid=1} {--userid=0} {--save=0}';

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
        $userid = $this->option("userid");
        $warehouseid = $this->option("warehouseid");
        $query = \App\Commodity::orderBy('id', 'asc');
        if ($userid) {
            $query->where('user_id', $userid);
        }


        $commodities = \App\Commodity::orderBy('id', 'asc')->get();
        foreach ($commodities as $commodity) {
            $barcode = $commodity->barCode;
            $sku = $commodity->SKU;
            $userId = $commodity->user_id;
            $declareChineseName = $commodity->declareChineseName;
            $declareEnglishName = $commodity->declareEnglishName;

            $storage = $commodity->storageByWarehouse($warehouseid);
            $inStockCount = $storage ? $commodity->totalCountByWarehouse($warehouseid) : 0;

            $container = $storage->container_id ?? '无';
            $sortingCount = $commodity->sortingCountByWarehouse($warehouseid);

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
            $list = [$barcode, $sku, $userId, $declareChineseName, $declareEnglishName, $inStockCount, $sortingCount, $outOfStockCount,$container];
            foreach ($list as $v) {
                $res[] = str_replace([" ", "　", "\t", "\n", "\r", ","], [" ", " ", " ", " ", " ", " "], $v);
            }
            $this->line(implode(",", $res));
        }
    }
}
