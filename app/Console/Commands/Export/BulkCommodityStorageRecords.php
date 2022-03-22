<?php

namespace App\Console\Commands\Export;

use App\InventoryLog;
use App\Services\ExcelWriter\OutboundOrderWriter;
use App\OrderAddress;
use App\OutboundOrder;
use League\Csv\Writer;
use Illuminate\Console\Command;

class BulkCommodityStorageRecords extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'export:bulk-commodity-storage-records
                            {--skip=0} {--limit=0} {--step=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出大宗产品库存列表';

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
        ini_set('memory_limit', '8G');

        $warehouses = \App\Warehouse::all();
        $userIds = [
            82538, 82380, 82133, 82365, 82086, 82430, 82493, 82461, 82499,
        ];

        $first = true;

        foreach ($warehouses as $warehouse) {
            $warehouseId = $warehouse->id;

            $items = \App\BulkCommodity::query()
                ->whereHas('storageItems.box.container', function ($query) use ($warehouseId) {
                    return $query->whereNotNull('user_id')
                        ->where('warehouse_id', $warehouseId)
                        ->orderBy('numeric_container_id', 'asc');
                })
                ->whereIn('user_id', $userIds)
                ->get();

            foreach ($items as $k => $item) {
                $storageItems = \App\BulkWarehouseStorage::getOrderedContainers($item->id, $warehouseId);
                $rows = [];
                foreach ($storageItems as $key => $val) {
                    $rows[$key]['container_id'] = $val->box->container->container_id;
                    $rows[$key]['tracking_no'] = $val->box->tracking_no;
                    $rows[$key]['mounted_count'] = $val->mounted_count;
                    $rows[$key]['time'] = $val->created_at->format('Y-m-d H:i:s');

                    if ($first) {
                        $this->line("UserID,Barcode,SKU,TrackingNumber,ContainerID,MountedCount,WarehouseID");
                        $first = false;
                    }

                    $this->line(implode(',', [
                        $item->user_id,
                        $item->barCode,
                        $item->SKU,
                        $rows[$key]['tracking_no'],
                        $rows[$key]['container_id'],
                        $rows[$key]['mounted_count'],
                        $warehouseId
                    ]));
                }
            }
        }
    }
}
