<?php

namespace App\Console\Commands\Manuals\Inventory;

use App\Commodity;
use App\CommodityWarehouse;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;

class CompletOldCommodityWarehouses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:inventory:complet-old-commodity-warehouses {--save=0} {--warehouse=0}';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '历史处理：把缺失的CommodityWarehouses补齐';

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

        if ($specWarehouse) {
            $warehouseIds = [$specWarehouse];
        } else {
            $warehouseIds = Warehouse::pluck('id');
        }

        $statistics = [];
        foreach ($warehouseIds as $wId) {
            $statistics[$wId] = ['saved' => 0, 'count' => 0];

            $lacks = Commodity::dontCache()->select('commodities.id as commodity_id')
                ->leftJoin('commodity_warehouses', function ($join) use ($wId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'commodities.id')
                        ->where('commodity_warehouses.warehouse_id', $wId);
                })->whereNull('commodity_warehouses.id')
                ->orderBy('commodity_id', 'asc')
                ->get('commodity_id');

            foreach ($lacks as $lack) {
                $cw = CommodityWarehouse::withTrashed()
                    ->where('commodity_id', $lack->commodity_id)
                    ->where('warehouse_id', $wId)
                    ->first();
                if ($cw) {
                    throw new \Exception('ERROR EXISTS: CommodityWarehouse=' . $cw->id);
                }

                $_msg = 'ADD CommodityWarehouse: cId=' . $lack->commodity_id . ' wId=' . $wId;
                $this->line($_msg);
                $statistics[$wId]['count']++;
                if ($toSave) {
                    $statistics[$wId]['saved']++;
                    $newCw = new CommodityWarehouse();
                    $newCw->commodity_id = $lack->commodity_id;
                    $newCw->warehouse_id = $wId;
                    $newCw->sorting_count = 0;
                    $newCw->save();
                    Helper::writeLog($log, $_msg);
                }
            }
        }

        Helper::writeLog($log, __CLASS__ . ' END :' . json_encode($statistics));
    }
}
