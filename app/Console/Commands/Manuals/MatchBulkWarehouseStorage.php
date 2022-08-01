<?php

namespace App\Console\Commands\Manuals;

use App\BulkWarehouseEntry;
use App\Exceptions\InventoryException;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\CommodityWarehouse;
use App\OutboundOrder;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;

class MatchBulkWarehouseStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:bulk-warehouse-storage {--entryid=0} {--truck=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '修复大宗头程包含的货物与其占用的储位中放置的货物数量一致';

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
        $entryId = $this->option('entryid');
        $isTruck = $this->option('truck') == 1;

        $entry = BulkWarehouseEntry::where('entryId', $entryId)->first();
        if (!$entry) {
            return;
        }

        $entryItems = [];
        foreach ($entry->items as $item) {
            if (!isset($entryItems[$item->commodity_id])) {
                $entryItems[$item->commodity_id] = 0;
            }
            $entryItems[$item->commodity_id] += $item->count;
        }

        try {
            foreach ($entryItems as $commodityId => $count) {
                $query = BulkStorageBoxItem::where('commodity_id', $commodityId)
                    ->whereHas('box', function ($query) use ($entryId) {
                        return $query->where('tracking_no', 'bulk_warehouse_entry-' . $entryId);
                    })
                    ->orderBy('id', 'asc')
                    ->orderBy('mounted_count', 'desc');
                $items = $query->get();
                $leftCount = $count;

                foreach ($items as $item) {
                    $countQuery = clone $query;
                    $itemSum = $countQuery->sum('mounted_count');

                    if ($itemSum > $count) {
                        $leftCount -= $item->mounted_count;
                        $item->mounted_count = 0;
                        $item->save();

                        $box = $item->box;
                        $box->tryRelease();

                        /** @var BulkWarehouseStorage $container */
                        $container = BulkWarehouseStorage::find($box->container_id);
                        $container->tryRelease();
                    }
                }
            }
        } finally {
            AppServiceProvider::appBusinessEnd();
        }
    }
}
