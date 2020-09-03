<?php

namespace App\Console\Commands\Manuals;

use Illuminate\Console\Command;
use App\Warehouse;
use App\Commodity;
use App\CommodityWarehouse;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\WarehouseStorageRake;
use App\BulkWarehouseStorage;

class InitWarehouse extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:warehouse {--warehouseid=1} {--step=1} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '对指定仓库进行数据初始化（小包库存、小包储位、大宗库存、大宗储位）';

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
        if ($this->option('step') == 99) {
            // Warehouse::create([
            //     'phone' => '7739402691',
            //     'postal_code' => '11933',
            //     'state' => 'NY',
            //     'city' => 'Calverton',
            //     'street1' => '350 Burman Blvd',
            //     'street2' => '',
            //     'contact_name' => 'PAC_NY',
            //     'country' => 'US',
            //     'code' => 'NY1',
            //     'type' => Warehouse::TYPE_OFFICIAL,
            //     'gmt_offset' => 'gmt-6',
            // ]);
            return;
        }

        $warehouseId = $this->option('warehouseid');
        $warehouse = Warehouse::find($warehouseId);

        if (!$warehouse) {
            return;
        }

        // 小包库存
        if ($this->option('step') == 1) {
            $commodityWarehouseCount = CommodityWarehouse::where('warehouse_id', $warehouseId)->count();
            $this->line("Commodity Warehouse " . $warehouseId . " Count: " . $commodityWarehouseCount);

            $commodities = Commodity::all();
            foreach ($commodities as $commodity) {
                $item = $commodity->warehouses()->where("warehouse_id", $warehouseId)->first();
                if (!$item) {
                    $this->line("Commodity " . $commodity->id . " Warehouse " . $warehouseId);

                    if ($this->option('save') == 1) {
                        $commodity->warehouses()->create([
                            'warehouse_id' => $warehouseId,
                            'sorting_count' => 0,
                        ]);
                    }
                }
            }
        }

        // 小包储位（每个仓库预设流通区20000个位置，不预设密集区位置）
        if ($this->option('step') == 2) {
            $maxContainerId = 20000;
            for ($containerId = 1; $containerId <= $maxContainerId; $containerId++) {
                $this->line("Create Warehouse Storage {$containerId}");

                if ($this->option('save') == 1) {
                    $exists = WarehouseStorageRake::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("Warehouse Storage {$containerId} Exists");
                        continue;
                    }

                    $rake = new WarehouseStorageRake();
                    $rake->container_id = $containerId;
                    $rake->warehouse_id = $warehouseId;
                    $rake->save();
                }
            }
        }

        // 大宗库存
        if ($this->option('step') == 3) {
            $commodityWarehouseCount = BulkCommodityWarehouse::where('warehouse_id', $warehouseId)->count();
            $this->line("Bulk Commodity Warehouse " . $warehouseId . " Count: " . $commodityWarehouseCount);

            $commodities = BulkCommodity::all();
            foreach ($commodities as $commodity) {
                $item = $commodity->warehouses()->where("warehouse_id", $warehouseId)->first();
                if (!$item) {
                    $this->line("Bulk Commodity " . $commodity->id . " Warehouse " . $warehouseId);

                    if ($this->option('save') == 1) {
                        $commodity->warehouses()->create([
                            'warehouse_id' => $warehouseId,
                            'storage_count' => 0,
                        ]);
                    }
                }
            }
        }

        // 大宗储位（每个仓库预设100个TRK卡车储位，预设普通储位AA1-AZ15）
        if ($this->option('step') == 4) {
            $maxContainers = 100;
            $truckCount = BulkWarehouseStorage::query()
                ->where('container_id', 'like', '%TRK%')
                ->where('warehouse_id', $warehouseId)
                ->count();

            if ($truckCount >= $maxContainers) {
                return;
            }

            for ($i = 1; $i <= $maxContainers; $i++) {
                $containerId = 'TRK' . $i;
                $this->line("Create Bulk Warehouse Storage Truck {$containerId}");

                if ($this->option('save') == 1) {
                    $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("Bulk Warehouse Storage Truck {$containerId} Exists");
                        continue;
                    }

                    $container = new BulkWarehouseStorage();
                    $container->container_id = $containerId;
                    $container->warehouse_id = $warehouseId;
                    $container->save();
                }
            }
        }

        if ($this->option('step') == 5) {
            $stickChar = "A";
            $containerCount = 15;
            for ($loopChar = ord('A'); $loopChar <= ord('Z'); $loopChar++) {
                $col = $stickChar . chr($loopChar);
                for ($i = 0; $i < $containerCount; $i++) {
                    $numericContainerID = '';
                    $containerId = $col . ($i + 1);
                    $this->line("Create Bulk Warehouse Storage Normal {$containerId}");

                    for ($j = 0; $j < strlen($containerId); $j++) {
                        $numericContainerID .= ord($containerId[$j]);
                    }

                    if ($this->option('save') == 1) {
                        $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                        if ($exists) {
                            $this->line("Bulk Warehouse Storage Normal {$containerId} Exists");
                            continue;
                        }

                        $container = new BulkWarehouseStorage();
                        $container->container_id = $containerId;
                        $container->warehouse_id = $warehouseId;
                        $container->numeric_container_id = $numericContainerID;
                        $container->save();
                    }
                }
            }
        }
    }
}
