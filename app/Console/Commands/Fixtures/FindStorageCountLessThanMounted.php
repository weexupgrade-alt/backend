<?php

namespace App\Console\Commands\Fixtures;

use App\Warehouse;
use App\BulkCommodity;
use Illuminate\Console\Command;

class FindStorageCountLessThanMounted extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'find:bulk-warehouse-storage-less-than-mounted
                            {--skip=0} {--limit=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '查找大宗产品StorageCount小于MountedCount';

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
        $bulkCommodities = BulkCommodity::all();
        $warehouses = Warehouse::where('id', '!=', 4)->get();

        foreach ($bulkCommodities as $commodity) {
            foreach ($warehouses as $warehouse) {
                $warehouseId = $warehouse->id;

                $mountedCount = $commodity->storageItems()->whereHas('box.container', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId);
                })->sum('mounted_count');
                $storageCount = $commodity->storageCountByWarehouseId($warehouseId);

                if ($storageCount < $mountedCount) {
                    $this->line("[" . $commodity->user_id . "] 条码 " . $commodity->barCode . " " . $warehouse->code . "仓库 StorageCount $storageCount 小于 MountedCount $mountedCount");
                }
            }
        }
    }
}
