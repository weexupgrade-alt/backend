<?php

namespace App\Console\Commands\Manuals;

use App\BulkWarehouseEntry;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\InventoryLog;
use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;

class MatchBulkStorageTruckToNormal extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'match:bulk-storage-truck-to-normal {--entryid=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '大宗头程上架到卡车储位改为上架到普通储位';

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

        if ($entryId == 0) {
            return;
        }

        $boxes = BulkStorageBox::where('tracking_no', 'bulk_warehouse_entry-' . $entryId)->get();
        $entry = BulkWarehouseEntry::where('entryId', $entryId)->first();

        foreach ($boxes as $box) {
            if (!starts_with($box->container->container_id, 'TRK')) {
                $this->line('Not truck storage.');

                return;
            }
        }

        try {
            \DB::transaction(function () use ($boxes, $entry) {
                foreach ($boxes as $box) {
                    foreach ($box->items as $item) {
                        $this->line('Release truck storage...' . $item->id);
                        $item->mounted_count = 0;
                        $item->save();
                    }

                    $box->tryRelease();
                    /** @var BulkWarehouseStorage $container */
                    $container = BulkWarehouseStorage::find($box->container_id);
                    $container->tryRelease();
                }

                $this->line('Hold normal storage...');
                // $warehouseBoxCollect = $entry->averageItemsToBoxes($entry->boxes->count(), false);
                // foreach ($warehouseBoxCollect as $warehouseBox) {
                //     $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
                //     $manager->setMeta(["entryId" => $entry->entryId]);
                //     $manager->doInventory();
                // }
            });
        } finally {
            AppServiceProvider::appBusinessEnd();
        }

    }
}
