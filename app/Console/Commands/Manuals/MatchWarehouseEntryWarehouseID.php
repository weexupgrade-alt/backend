<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseStorageRake;

class MatchWarehouseEntryWarehouseID extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:warehouse-entry-warehouse-id
                            {--skip=0} {--limit=0} {--save=0} {--userid=0} {--pid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复指定头程订单包含货物所属仓库与订单所属仓库不符';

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
        $query = WarehouseEntry::query()->orderBy('id', 'asc');

        if ($this->option('userid') != 0) {
            $query = $query->where('user_id', $this->option('userid'));
        }

        if ($this->option('pid') != 0) {
            $query = $query->where('id', $this->option('pid'));
        }

        if ($this->option('skip') != 0) {
            $query = $query->skip($this->option('skip'));
        }

        if ($this->option('limit') != 0) {
            $query = $query->take($this->option('limit'));
        }

        $entries = $query->get();

        \DB::transaction(function () use ($entries) {
            $bar = $this->output->createProgressBar(count($entries));

            foreach ($entries as $entry) {
                $bar->advance();

                $warehouseId = $entry->warehouse_id;

                foreach ($entry->items as $item) {
                    if (!$item->commodity) {
                        continue;
                    }

                    $sku = $item->commodity->SKU;
                    $barCode = $item->commodity->barCode;

                    $oldCommodity = Commodity::find($item->commodity_id);
                    $commodity = Commodity::where("SKU", $sku)
                        ->where("barCode", $barCode)
                        ->where("warehouse_id", $warehouseId)
                        ->first();

                    if ($item->commodity->warehouse_id == $warehouseId) {
                        continue;
                    }

                    $this->line("-> 找到[{$item->commodity->id}]使用错误的仓库ID: {$item->commodity->warehouse_id}, 实际应为: {$warehouseId}");

                    if ($this->option('save') == 0) {
                        continue;
                    }

                    $item->commodity_id = $commodity->id;
                    $item->save();

                    $count = $item->real_count;

                    $wrongRack = WarehouseStorageRake::where('commodity_id', $oldCommodity->id)->first();
                    if ($wrongRack) {
                        $wrongRack->count -= $count;
                        $wrongRack->save();
                    }

                    $rigntRack = WarehouseStorageRake::where('commodity_id', $commodity->id)->first();
                    if ($rigntRack) {
                        $rigntRack->count += $count;
                        $rigntRack->save();
                    }
                }
            }

            $bar->finish();
        });
    }
}
