<?php

namespace App\Console\Commands\Manuals;

use App\Providers\AppServiceProvider;
use Illuminate\Console\Command;
use App\User;
use App\Warehouse;
use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntryError;

class EmptyBulkCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'empty:bulk-commodity-storage {--warehouseid=0} {--userid=0} {--disableuser=0} {--clearcount=0} {--save=0}';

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
        $userIds = $this->option('userid');

        if ($userIds == 0) {
            return;
        }

        if (str_contains($userIds, ',')) {
            $userIds = explode(',', $userIds);
        } else {
            $userIds = [$userIds];
        }

        foreach ($userIds as $userId) {
            $warehouseIds = Warehouse::columnList('id');
            if ($this->option('warehouseid') != 0) {
                $warehouseIds = [$this->option('warehouseid')];
            }

            $returnPlanErrors = ReturnPlanEntryError::where('user_id', $userId)->get();
            $this->line('==> ' . $userId . ' Found return plan entry errors ' . count($returnPlanErrors) . '...');

            if ($this->option('save') != 0) {
                foreach ($returnPlanErrors as $returnPlanError) {
                    $returnPlanError->delete();
                    $this->line($returnPlanError->barcode . '[' . $returnPlanError->count . ']' . ' cleared...');
                }
            }

            foreach ($warehouseIds as $warehouseId) {
                $storages = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('user_id', $userId)->get();

                if (count($storages) > 0) {
                    $this->line('==> ' . $userId . ' Found bulk storages ' . '[' . $warehouseId . '] ' . count($storages) . '...');
                }

                if ($this->option('save') != 0) {
                    foreach ($storages as $storage) {
                        foreach ($storage->storageBoxes as $box) {
                            foreach ($box->items as $item) {
                                $item->mounted_count = 0;
                                $item->save();

                                $box->tryRelease();
                                $storage->tryRelease();
                            }
                        }
                        $this->line($storage->container_id . '[' . $warehouseId . ']' . ' cleared...');
                    }
                }

                $commodities = BulkCommodity::where('user_id', $userId)->get();

                if (count($commodities) > 0) {
                    $this->line('==> ' . $userId . ' Found bulk commodities ' . '[' . $warehouseId . '] ' . count($commodities) . '...');
                }

                if ($this->option('save') != 0 && $this->option('clearcount') != 0) {
                    foreach ($commodities as $commodity) {
                        $w = $commodity->warehouses()->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
                        if (!$w) {
                            continue;
                        }

                        $w->storage_count = 0;
                        $w->save();
                    }
                }
            }

            if ($this->option('save') != 0 && $this->option('disableuser') != 0) {
                $user = User::find($userId);
                $user->state = 'disabled';
                $user->save();
                $this->line('==> Disable user ' . $userId);
            }
        }

        AppServiceProvider::appBusinessEnd();
    }
}
