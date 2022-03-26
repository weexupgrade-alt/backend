<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkWarehouseEntry;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use App\Warehouse;

class InitWarehousesStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:warehouses-storage {--user_id=""}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '初始化仓储2.0小包储位数据';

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
        set_time_limit(0);
        $user_id = $this->option('user_id');
        if (!$user_id) {
            echo "没有传入用户id";
            return;
        }
        echo '小包储位迁移开始:'  . date('H:i:s') . "\r\n";

        \DB::transaction(function () use ($user_id) {
            /**
             * 1 获取某个用户的全部商品
             * 2 判断商品是否在流通区和密集区是否有库存，如果没有则跳过查找下一个商品的数据
             * 3 根据商品先查找流通区 如果流通区存在 则获取流通区的储位作为新仓租的储位id,如果流通区不存在，因为有库存所以密集区必然有数据，库存只在密集区存在，则分配18000以后的储位
             * 4 根据商品id和warehouse_id 查找log
             **/

            $commodites = Commodity::where('user_id', $user_id)->get();

            foreach ($commodites as $commodity) {
                $warehouses = Warehouse::orderBy('id', 'asc')->get();
                foreach ($warehouses as $warehouse) {
                     //判断商品是否还有库存(流通区+密集区)，如果没有库存则跳过
                    $totalCount = $commodity->rackCountByWarehouse($warehouse->id) + $commodity->stackCountByWarehouse($warehouse->id);
                    if ($totalCount == 0) {
                        continue;
                    }

                    //根据商品先查找流通区 如果流通区存在 则获取流通区的储位作为新仓租的储位id,如果流通区不存在，因为有库存所以密集区必然有数据，库存只在密集区存在，则分配18000以后的储位
                    $containerId = null;
                    $res = WarehouseStorageRake::where(['commodity_id' => $commodity->id, 'warehouse_id' => $warehouse->id])->first();
                    if ($res) {
                        $containerId = $res->container_id;
                    }


                    $storage = $this->holdStorage($commodity->id, $warehouse->id, $containerId);
                    //根据商品id和warehouse_id 查找log
                    $inventoryLogs = $this->getInvtoryLog($commodity->id, $warehouse->id);
                    foreach ($inventoryLogs as $log) {
                        $this->changeStorageCount($log, $storage);
                    }
                }
            }
        });

        echo '小包储位迁移结束:'  . date('H:i:s') . "\r\n";
    }

    public function deduceCount($deduceQuantity, $commodityId, $warehouseId)
    {
        $storage = WarehousesStorageCommodity::where([
            'warehouse_id' => $warehouseId,
            'commodity_id' => $commodityId,
        ])
            ->where('mounted_count', '>', 0)
            ->orderBy('id', 'asc')
            ->first();

        if (!$storage) {
            echo "没有储位" . "\r\n";
            return;
        }
        $storageCommodity = $storage->mounted_count;
        $storage->mounted_count = $deduceQuantity > $storageCommodity ? 0 : $storageCommodity - $deduceQuantity;
        $storage->save();

        //是否有剩余 如果有则继续寻找下一批次
        $leftCount = $deduceQuantity  > $storageCommodity ? $deduceQuantity - $storageCommodity : 0;

        if ($leftCount > 0) {
            return $this->deduceCount($leftCount, $commodityId, $warehouseId);
        }
    }


    public function holdStorage($commodityId, $warehouseId, $containerId)
    {

        echo "储位占用开始 \r\n";
        $storage = WarehousesStorage::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        if (!$storage) {
            //如果没有关联的储位 则存入18000之后的储位
            $query = WarehousesStorage::where('warehouse_id', $warehouseId)
                ->whereNull('commodity_id');
            if ($containerId) {
                $query->where('container_id',  $containerId);
            } else {
                $query->where('container_id', '>=', 18000);
            }
            $storage = $query->first();
            $storage->commodity_id =  $commodityId;
            $storage->save();
        }
        return $storage;
    }

    /*
        根据inventory_logs恢复批次数据，按照先进先出原则增减库存数
    */
    public function getInvtoryLog($commodityId, $warehouseId)
    {
        $query =  InventoryLog::where([
            'commodityId' => $commodityId,
            'warehouse_id' => $warehouseId,
        ]);
        return $query->orderBy('id', 'asc')->get();
    }


    public function  changeStorageCount($log, $storage)
    {
        $newLog = $log->replicate();
        //入库添加库存
        if ($log->addQuantity > 0) {
            $storageCommodity = WarehousesStorageCommodity::create([
                'container_id' => $storage->container_id,
                'warehouse_id' => $log->warehouse_id,
                'put_on_at' => $log->created_at->format('Y-m-d H:i:s'),
                'count' => $log->addQuantity,
                'source' => $log->changeMethod,
                'mounted_count' => $log->addQuantity,
                'commodity_id' => $log->commodityId,
                'user_id' => $log->user_id
            ]);

            $newLog->storage_area = $storageCommodity->id;

            Helper::WriteLog(
                'rake_trans_records',
                "addcount : [old_container_id] " . $log->containerId . " [new_container_id] " .  $storage->container_id
                    . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $log->addQuantity . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                    . " [storage_commodity_id] " .  $storageCommodity->id
            );
        }

        //出库扣减库存
        if ($log->deduceQuantity > 0) {
            $this->deduceCount($log->deduceQuantity, $storage->commodity_id, $log->warehouse_id);
        }
        $newLog->remark = '新仓租储位迁移';
        $newLog->save();
    }
}
