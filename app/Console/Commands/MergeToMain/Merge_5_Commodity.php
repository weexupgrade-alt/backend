<?php

namespace App\Console\Commands\MergeToMain;

use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\User;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WarehouseStorageRake;
use Illuminate\Console\Command;
use App\Warehouse;

class Merge_5_Commodity extends Command
{
    protected $signature = 'merge_5:commodity {--state=""}';

    protected $description = '合并第5步，小包批次还原，通过指定类型 state: disabled / limited / active';

    public $log_data = "merge_5_data";

    public function handle()
    {
        set_time_limit(0);
        $state = $this->option('state');
        if (empty($state)) {
            dd("未有指定用户类型");
        }

        $grey_users_id = \DB::connection('pg_grey')->table('users')->get()->pluck('id')->toArray();
        $this->line("取到grey的用户是" . json_encode($grey_users_id));

        $user_ids = \DB::table("users")->where("state",$state)
            ->whereNotIn('id',$grey_users_id)
            ->orderBy('last_logged_at')->get()->pluck('id')->toArray();

        $count_user = count($user_ids);
        foreach ($user_ids as $user_index => $user_id) {

            $this->log_data = "merge_5_data_" .$user_id;

            \DB::transaction(function () use ($count_user, $user_index, $user_id) {
                $this->line("开始还原 {$user_id}");
                /**
                 * 1 获取某个用户的全部商品
                 * 2 判断商品是否在流通区和密集区是否有库存，如果没有则跳过查找下一个商品的数据
                 * 3 根据商品先查找流通区 如果流通区存在 则获取流通区的储位作为新仓租的储位id,如果流通区不存在，因为有库存所以密集区必然有数据，库存只在密集区存在，则分配18000以后的储位
                 * 4 根据商品id和warehouse_id 查找log
                 **/
                $commodites = Commodity::where('user_id', $user_id)->get();
                $total = count($commodites);

                foreach ($commodites as $index => $commodity) {
                    $warehouses = Warehouse::orderBy('id', 'asc')->get();
                    foreach ($warehouses as $warehouse) {
                        //判断商品是否还有库存(流通区+密集区)，如果没有库存则跳过
                        $totalCount = $commodity->rackCountByWarehouse($warehouse->id) + $commodity->stackCountByWarehouse($warehouse->id);
                        $pos = "$user_index / $count_user => " . ($index + 1) . "/" . $total . " => ";
                        if ($totalCount == 0) {
                            $this->line($pos. "当前商品没有库存{$commodity->id}，无需还原");
                            continue;
                        }

                        //根据商品先查找流通区 如果流通区存在 则获取流通区的储位作为新仓租的储位id,如果流通区不存在，因为有库存所以密集区必然有数据，库存只在密集区存在，则分配18000以后的储位
                        $containerId = null;
                        $res = WarehouseStorageRake::where(['commodity_id' => $commodity->id, 'warehouse_id' => $warehouse->id])->first();
                        if ($res) {
                            $containerId = $res->container_id;
                            $this->line($pos. "查找到 {$commodity->id}的储位为 {$containerId} ");
                        }

                        $storage = $this->holdStorage($commodity->id, $warehouse->id, $containerId);
                        //根据商品id和warehouse_id 查找 log
                        $inventoryLogs = $this->getInvtoryLog($commodity->id, $warehouse->id);
                        $this->line($pos. "查找到{$commodity->id} 出入库历史");
                        foreach ($inventoryLogs as $log) {
                            $this->changeStorageCount($log, $storage);
                        }
                    }
                }
            });
        }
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
            $this->warn("没有储位{$commodityId} $warehouseId");
            return;
        }
        $this->line("为当前批次{$storage->id}，数量{$storage->mounted_count},减去数量{$deduceQuantity}");
        Helper::writeLog($this->log_data, $storage);  //减之前
        $storageCommodity = $storage->mounted_count;
        $storage->mounted_count = $deduceQuantity > $storageCommodity ? 0 : $storageCommodity - $deduceQuantity;
        $storage->save();
        Helper::writeLog($this->log_data, $storage); //减之后

        //是否有剩余 如果有则继续寻找下一批次
        $leftCount = $deduceQuantity > $storageCommodity ? $deduceQuantity - $storageCommodity : 0;

        if ($leftCount > 0) {
            return $this->deduceCount($leftCount, $commodityId, $warehouseId);
        }
    }


    public function holdStorage($commodityId, $warehouseId, $containerId)
    {
        $this->line("为 $commodityId, $warehouseId, 查找或储位");
        $storage = WarehousesStorage::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        if (!$storage) {
            //如果没有关联的储位 则存入18000之后的储位
            $query = WarehousesStorage::where('warehouse_id', $warehouseId)
                ->whereNull('commodity_id');
            if ($containerId) {
                $query->where('container_id', $containerId);
            } else {
                $query->where('container_id', '>=', 18000);
            }

            $storage = $query->first();
            $storage->commodity_id = $commodityId;
            $storage->save();
            $this->line("$commodityId, $warehouseId,找不到储位，分配18000之后的");
            Helper::writeLog($this->log_data, $storage);
        }
        return $storage;
    }

    /*
        根据inventory_logs恢复批次数据，按照先进先出原则增减库存数
    */
    public function getInvtoryLog($commodityId, $warehouseId)
    {
        $query = InventoryLog::where([
            'commodityId' => $commodityId,
            'warehouse_id' => $warehouseId,
        ]);
        return $query->orderBy('id', 'asc')->get();
    }

    public function changeStorageCount($log, $storage)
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

            $this->line("入库，写入批次" . $storageCommodity->id);
            Helper::writeLog($this->log_data, json_encode($storageCommodity));
        }

        //出库扣减库存
        if ($log->deduceQuantity > 0) {
            $this->deduceCount($log->deduceQuantity, $storage->commodity_id, $log->warehouse_id);
        }
        $newLog->remark = '新仓租储位迁移';
        $newLog->save();
    }
}
