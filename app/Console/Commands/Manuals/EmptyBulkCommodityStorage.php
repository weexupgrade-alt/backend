<?php

namespace App\Console\Commands\Manuals;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Exceptions\InventoryException;
use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntryError;
use App\Services\UserPanel\UserPanelService;

class EmptyBulkCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'empty:bulk-commodity-storage {--warehouseid=0} {--save=0} {--disableuser}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清空大宗产品所有库存';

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
        $userIds = [];

        try {
            foreach ($userIds as $userId) {
                $warehouseIds = Warehouse::columnList('id');
                if ($this->option('warehouseid') != 0) {
                    $warehouseIds = [$this->option('warehouseid')];
                }

                $returnPlanErrors = ReturnPlanEntryError::where('user_id', $userId)->get();
                $this->line('==> ' . $userId . ' Found return plan entry errors ' . count($returnPlanErrors) . '...');

                if ($this->option('save') == 1) {
                    foreach ($returnPlanErrors as $returnPlanError) {
                        $returnPlanError->delete();
                        $this->line('ReturnPlanError: ' . $returnPlanError->barcode . '[' . $returnPlanError->count . ']' . ' cleared...');
                    }
                }

                foreach ($warehouseIds as $warehouseId) {
                    $storages = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('user_id', $userId)->get();

                    if (count($storages) > 0) {
                        $this->line('==> ' . $userId . ' Found bulk storages ' . '[' . $warehouseId . '] ' . count($storages) . '...');
                    }

                    if ($this->option('save') != 0) {
                        /** @var BulkWarehouseStorage $storage */
                        foreach ($storages as $storage) {
                            /** @var BulkStorageBox $box */
                            foreach ($storage->storageBoxes as $box) {
                                /** @var BulkStorageBoxItem $item */
                                foreach ($box->items as $item) {
                                    $this->line(json_encode($storage));
                                    $item->mounted_count = 0;
                                    $item->save();

                                    $box->tryRelease();
                                }
                                $storage->tryRelease();
                            }
                            $this->line('BulkWarehouseStorage: ' . $storage->container_id . '[' . $warehouseId . ']' . ' cleared...');
                        }
                    }

                    $commodities = BulkCommodity::where('user_id', $userId)->get();

                    if (count($commodities) > 0) {
                        $this->line('==> ' . $userId . ' Found bulk commodities ' . '[' . $warehouseId . '] ' . count($commodities) . '...');
                    }

                    if ($this->option('save') != 0) {
                        foreach ($commodities as $commodity) {
                            $w = $commodity->warehouses()->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
                            if (!$w) {
                                continue;
                            }

                            $w->total_mounted_count = 0;
                            $w->save();
                        }
                    }
                }

                if ($this->option('disableuser')) {
                    $service = new UserPanelService();
                    $service->changeUserStatus($userId, 'disabled');
                    $this->line('==> ' . $userId . ' user disabled...');
                }
            }
        } finally {
            AppServiceProvider::appBusinessEnd();
        }
    }
}
