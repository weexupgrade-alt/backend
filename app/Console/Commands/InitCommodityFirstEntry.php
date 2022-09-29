<?php

namespace App\Console\Commands;

use App\BulkCommodity;
use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use Illuminate\Console\Command;

class InitCommodityFirstEntry extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:commodity-first_entry';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'init commodity first entry';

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
     */
    public function handle()
    {
        // 查询已经头程上架过，且首次头程上架状态被初始化为true的数据，更新首次头程上架为false
        Commodity::query()
            ->select("commodities.id")
            ->leftJoin("warehouse_entry_box_items", "commodities.id", "=", "warehouse_entry_box_items.commodity_id")
            ->whereNotNull("warehouse_entry_box_items.commodity_id")
            ->where("commodities.first_entry", Commodity::FIRST_ENTRY_YES)
            ->groupBy("commodities.id")
            ->update(['commodities.first_entry'=> Commodity::FIRST_ENTRY_NO]);

        BulkCommodity::query()
            ->select("bulk_commodities.id")
            ->leftJoin("bulk_warehouse_entry_box_items", "bulk_commodities.id", "=", "bulk_warehouse_entry_box_items.commodity_id")
            ->whereNotNull("bulk_warehouse_entry_box_items.commodity_id")
            ->where("bulk_commodities.first_entry", Commodity::FIRST_ENTRY_YES)
            ->groupBy("bulk_commodities.id")
            ->update(['bulk_commodities.first_entry'=> Commodity::FIRST_ENTRY_NO]);
    }
}
