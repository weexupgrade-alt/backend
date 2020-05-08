<?php

namespace App\Console\Commands\Fixtures;

use App\Warehouse;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;

class FindStorageDuplicateSKU extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'find:storage-duplicate-sku';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同SKU占用了多个小包储位';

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
        $warehouses = Warehouse::all();
        foreach ($warehouses as $warehouse) {
            $rakes = WarehouseStorageRake::where('warehouse_id', $warehouse->id)->whereNotNull('commodity_id')->get()->pluck('commodity_id');
            $all = $rakes->all();
            $diff = [];
            foreach ($all as $a) {
                if (!isset($diff[$a])) {
                    $diff[$a] = 0;
                }
                $diff[$a]++;
            }
            $this->line($warehouse->id . " -> Rake duplicate: " . collect($diff)->filter(function ($value, $key) {
                return $value > 1;
            }));

            $stacks = WarehouseStorageStack::where('warehouse_id', $warehouse->id)->whereNotNull('commodity_id')->get()->pluck('commodity_id');
            $all = $stacks->all();
            $diff = [];
            foreach ($all as $a) {
                if (!isset($diff[$a])) {
                    $diff[$a] = 0;
                }
                $diff[$a]++;
            }
            $this->line($warehouse->id . " -> Stack duplicate: " . collect($diff)->filter(function ($value, $key) {
                return $value > 1;
            }));
        }
    }
}
