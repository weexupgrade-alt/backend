<?php

namespace App\Console\Commands\Manuals\Init;

use App\WarehousesStorage;
use Illuminate\Console\Command;
use App\Warehouse;
use App\Commodity;
use App\CommodityWarehouse;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InitWarehouse extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:init:warehouse {--warehouseid=1} {--step=1} {--save=0}';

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
            Warehouse::create([
                'code' => 'TX2',
                'country' => 'US',
                'contact_name' => 'PAC_TX',
                'phone' => '7739402691',
                'postal_code' => '77085',
                'state' => 'TX',
                'city' => 'Houston',
                'street1' => '6920 Brasada Dr Houston',
                'street2' => '',
                'type' => Warehouse::TYPE_JOINED,
                'gmt_offset' => 'Etc/GMT+6',
            ]);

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
            $this->line('Commodity Warehouse ' . $warehouseId . ' Count: ' . $commodityWarehouseCount);

            $commodities = Commodity::all();
            foreach ($commodities as $commodity) {
                $item = $commodity->warehouses()->where('warehouse_id', $warehouseId)->first();
                if (!$item) {
                    $this->line('Commodity ' . $commodity->id . ' Warehouse ' . $warehouseId);

                    if ($this->option('save') == 1) {
                        $commodity->warehouses()->create([
                            'warehouse_id' => $warehouseId,
                            'sorting_count' => 0,
                        ]);
                    }
                }
            }
        }

        // 小包储位设置的储位个数
        if ($this->option('step') == 2) {
            $maxContainerId = 20000;
            for ($containerId = 1; $containerId <= $maxContainerId; $containerId++) {
                $this->line("Create Warehouse Storage {$containerId}");
                if ($this->option('save') == 1) {
                    $exists = WarehousesStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("小包储位已存在 {$containerId} Exists");
                        continue;
                    }
                    WarehousesStorage::create(['container_id' => $containerId, 'warehouse_id' => $warehouseId]);
                }
            }
//            $this->noticeDispatchSyncStorage();
        }

        // 大宗库存
//        if ($this->option('step') == 3) {
//            $commodityWarehouseCount = BulkCommodityWarehouse::where('warehouse_id', $warehouseId)->count();
//            $this->line('Bulk Commodity Warehouse ' . $warehouseId . ' Count: ' . $commodityWarehouseCount);
//
//            $commodities = Commodity::all();
//            foreach ($commodities as $commodity) {
//                $item = $commodity->warehouses()->where('warehouse_id', $warehouseId)->first();
//                if (!$item) {
//                    $this->line('Bulk Commodity ' . $commodity->id . ' Warehouse ' . $warehouseId);
//
//                    if ($this->option('save') == 1) {
//                        $commodity->warehouses()->create([
//                            'warehouse_id' => $warehouseId,
//                            'total_mounted_count' => 0,
//                        ]);
//                    }
//                }
//            }
//        }

        // 大宗储位（每个仓库预设500个TRK卡车储位，预设普通储位AA1-AZ15）
        if ($this->option('step') == 4) {
            $maxContainers = 500;
            $startContainerId = $this->getLastBulkContainerId();
            $truckCount = BulkWarehouseStorage::query()
                ->where('type', BulkWarehouseStorage::TYPE_TRUCK)
                ->where('warehouse_id', $warehouseId)
                ->count();

            if ($truckCount >= $maxContainers) {
                return;
            }

            for ($i = 1; $i <= $maxContainers; $i++) {
                /** @var string $containerId */
                $containerId = $startContainerId;
                $letterContainerId = 'TRK' . $i;
                $this->line("Create Bulk Warehouse Storage Truck {$containerId}");

                if ($this->option('save') == 1) {
                    $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("Bulk Warehouse Storage Truck {$containerId} Exists");
                        continue;
                    }

                    $container = new BulkWarehouseStorage();
                    $container->container_id = $containerId;
                    $container->letter_container_id = $letterContainerId;
                    $container->warehouse_id = (int)$warehouseId;
                    $container->type = BulkWarehouseStorage::TYPE_TRUCK;
                    $container->save();
                }
                $startContainerId++;
            }
//            $this->noticeDispatchSyncStorage();
        }

        if ($this->option('step') == 5) {
            $maxContainers = 500;
            $startContainerId = $this->getLastBulkContainerId();
            $truckCount = BulkWarehouseStorage::query()
                ->where('type', BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK)
                ->where('warehouse_id', $warehouseId)
                ->count();

            if ($truckCount >= $maxContainers) {
                return;
            }

            for ($i = 1; $i <= $maxContainers; $i++) {
                /** @var string $containerId */
                $containerId = $startContainerId;
                $letterContainerId = 'RLTRK' . $i;
                $this->line("Create Bulk Warehouse Storage Transport Truck {$containerId}");

                if ($this->option('save') == 1) {
                    $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("Bulk Warehouse Storage Transport Truck {$containerId} Exists");
                        continue;
                    }

                    $container = new BulkWarehouseStorage();
                    $container->letter_container_id = $letterContainerId;
                    $container->container_id = $containerId;
                    $container->warehouse_id = (int)$warehouseId;
                    $container->type = BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK;
                    $container->save();
                }

                $startContainerId++;
            }

//            $this->noticeDispatchSyncStorage();
        }

        if ($this->option('step') == 6) {
            $startContainerId = $this->getLastBulkContainerId();
            $stickChar = 'A';
            $containerCount = 15;
            for ($loopChar = ord('A'); $loopChar <= ord('Z'); $loopChar++) {
                $col = $stickChar . chr($loopChar);
                for ($i = 0; $i < $containerCount; $i++) {
                    $numericContainerID = '';
                    /** @var string $containerId */
                    $containerId = $startContainerId;
                    $letterContainerId = $col . ($i + 1);
                    $this->line("Create Bulk Warehouse Storage Normal {$containerId}");
                    for ($j = 0; $j < strlen($letterContainerId); $j++) {
                        $numericContainerID .= ord($letterContainerId[$j]);
                    }

                    if ($this->option('save') == 1) {
                        $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                        if ($exists) {
                            $this->line("Bulk Warehouse Storage Normal {$containerId} Exists");
                            continue;
                        }

                        $container = new BulkWarehouseStorage();
                        $container->container_id = $containerId;
                        $container->letter_container_id = $letterContainerId;
                        $container->warehouse_id = (int)$warehouseId;
                        $container->type = BulkWarehouseStorage::TYPE_BOX;
                        $container->numeric_container_id = intval($numericContainerID);
                        $container->save();
                    }
                    $startContainerId++;
                }
            }
//            $this->noticeDispatchSyncStorage();
        }

        if ($this->option('step') == 7) {
            $maxContainers = 500;
            $startContainerId = $this->getLastBulkContainerId();
            $truckCount = BulkWarehouseStorage::query()
                ->where('type', BulkWarehouseStorage::TYPE_TRANSPORT_BOX)
                ->where('warehouse_id', $warehouseId)
                ->count();

            if ($truckCount >= $maxContainers) {
                return;
            }

            for ($i = 1; $i <= $maxContainers; $i++) {
                /** @var string $containerId */
                $containerId = $startContainerId;
                $letterContainerId = 'RL' . $i;
                $this->line("Create Bulk Warehouse Storage Transport Box {$containerId}");

                if ($this->option('save') == 1) {
                    $exists = BulkWarehouseStorage::where('warehouse_id', $warehouseId)->where('container_id', $containerId)->first();
                    if ($exists) {
                        $this->line("Bulk Warehouse Storage Transport Box {$containerId} Exists");
                        continue;
                    }

                    $container = new BulkWarehouseStorage();
                    $container->letter_container_id = $letterContainerId;
                    $container->container_id = $containerId;
                    $container->warehouse_id = (int)$warehouseId;
                    $container->type = BulkWarehouseStorage::TYPE_TRANSPORT_BOX;
                    $container->save();
                }

                $startContainerId++;
//                $this->noticeDispatchSyncStorage();
            }
        }
    }

    # 通知 dispatch 同步储位
//    public function noticeDispatchSyncStorage()
//    {
//        $dispatch = app('dispatch_service');
//        $dispatch->syncStorage();
//    }

    public function getLastBulkContainerId()
    {
        // 查询大宗最大储位编号
        $lastBulkContainer = BulkWarehouseStorage::query()
            ->orderByDesc(DB::raw('container_id::integer'))
            ->first();
        $lastBulkContainerId = isset($lastBulkContainer->container_id) ? (int)$lastBulkContainer->container_id + 1 : 100000;
        $lastBulkContainerId = explode('(', (string)$lastBulkContainerId)['0'];
        Log::info('lastBulkContainerId:' . $lastBulkContainerId);

        return $lastBulkContainerId;
    }
}
