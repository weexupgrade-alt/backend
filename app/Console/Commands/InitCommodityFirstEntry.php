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
    protected $signature = 'init:commodity-firstEntry';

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
        \Illuminate\Support\Facades\DB::listen(function ($query) {
            $connection = $query->connection;

            $grammar = $connection->getQueryGrammar();

            $bindings = [];
            foreach ($query->bindings as $key => $value) {
                // We need to transform all instances of DateTimeInterface into the actual
                // date string. Each query grammar maintains its own date string format
                // so we'll just ask the grammar for the format to get from the date.
                if ($value instanceof \DateTimeInterface) {
                    $bindings[$key] = $value->format($grammar->getDateFormat());
                } elseif ($value === false) {
                    $bindings[$key] = 0;
                } else {
                    $bindings[$key] = $value;
                }
            }

            $replaced = preg_replace_callback('/\?/', function($match) use (&$bindings) {
                $replace = array_shift($bindings);
                return gettype($replace) === "string" ? "'$replace'" : $replace;
            }, $query->sql);
            \Illuminate\Support\Facades\Log::error($replaced);
            echo "\n";
        });

        // 查询已经头程上架过，且首次头程上架状态被初始化为true的数据，更新首次头程上架为false
        Commodity::query()
            ->select("commodities.id")
            ->leftJoin("warehouse_entry_box_items", "commodities.id", "=", "warehouse_entry_box_items.commodity_id")
            ->whereNotNull("warehouse_entry_box_items.commodity_id")
            ->where("commodities.firstEntry", Commodity::FIRST_ENTRY_YES)
            ->groupBy("commodities.id")
            ->update(['commodities.firstEntry'=> Commodity::FIRST_ENTRY_NO]);

        BulkCommodity::query()
            ->select("bulk_commodities.id")
            ->leftJoin("bulk_warehouse_entry_box_items", "bulk_commodities.id", "=", "bulk_warehouse_entry_box_items.commodity_id")
            ->whereNotNull("bulk_warehouse_entry_box_items.commodity_id")
            ->where("bulk_commodities.firstEntry", Commodity::FIRST_ENTRY_YES)
            ->groupBy("bulk_commodities.id")
            ->update(['bulk_commodities.firstEntry'=> Commodity::FIRST_ENTRY_NO]);
    }
}
