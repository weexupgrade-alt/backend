<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkWarehouseEntry;
use App\Helper;
use App\InventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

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
        if (!$user_id){
            echo "没有传入用户id";
            return;
        }

        \DB::transaction(function () use ($user_id) {
            //同步流通区数据
            $res = WarehouseStorageRake::whereNotNull('commodity_id')
                ->whereHas('commodity', function (Builder $query) use ($user_id){
                    $query->where('user_id', $user_id);
                })
                ->orderBy('id', 'asc')->get();
            foreach ($res as $val) {
                //查找warehousesStorage是否有数据
                if ($val->count != NULL) {
                    $storage = WarehousesStorage::where([
                        'commodity_id' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                        'container_id' => $val->container_id
                    ])->orderBy('id', 'asc')->first();
                    if (!$storage) {
                        $storage = WarehousesStorage::where([
                            'warehouse_id' => $val->warehouse_id,
                            'container_id' => $val->container_id
                        ])
                            ->whereNull('commodity_id')
                            ->orderBy('id', 'asc')->first();

                            $storage->commodity_id =  $val->commodity_id;
                            $storage->save();
                    }

                    /*根据inventory_logs恢复批次数据，按照先进先出原则增减库存数*/

                    //先添加库存
                    $inventoryLogs = InventoryLog::where([
                        'commodityId' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                        'storage_area' => 'rack',
                        'containerId' => $val->container_id
                    ])
                        ->where('addQuantity', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get();

                    foreach ($inventoryLogs as $log) {


                        $storageCommodity = WarehousesStorageCommodity::create([
                            'container_id' => $storage->container_id,
                            'warehouse_id' => $val->warehouse_id,
                            'put_on_at' => $log->created_at->format('Y-m-d H:i:s'),
                            'count' => $log->addQuantity,
                            'source' => $log->changeMethod,
                            'mounted_count' => $log->addQuantity,
                            'commodity_id' => $val->commodity_id,
                            'user_id' => $log->user_id
                        ]);

                        //记录迁移日志
                        $newLog= $log->replicate();
                        $newLog->storage_area = $storageCommodity->id;
                        $newLog->remark = '新仓租储位迁移';
                        $newLog->save();

                        Helper::WriteLog(
                            'rake_trans_records',
                            "addcount : [old_container_id] " . $val->old_container_id . " [new_container_id] " .  $storage->container_id
                                . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $val->count . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                                . " [storage_commodity_id] " .  $storageCommodity->id
                        );
                    }

                    //扣减库存
                    $inventoryLogs = InventoryLog::where([
                        'commodityId' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                        'storage_area' => 'rack',
                        'containerId' => $val->container_id
                    ])
                        ->where('deduceQuantity', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get();

                    foreach ($inventoryLogs as $log) {
                        $deduceQuantity = $log->deduceQuantity;
                        $this->deduceCount($deduceQuantity, $val);
                        //记录迁移日志
                        $newLog= $log->replicate();
                        $newLog->remark = '新仓租储位迁移';
                        $newLog->save();
                    }
                }
            }

            //同步密集区数据
            $res = WarehouseStorageStack::whereNotNull('commodity_id')
                ->whereHas('commodity', function (Builder $query) use ($user_id){
                $query->where('user_id', $user_id);
            })->get();
            foreach ($res as $val) {
                //查找warehousesStorage是否有数据

                if ($val->count != NULL) {
                    $storage = WarehousesStorage::where([
                        'commodity_id' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                    ])->orderBy('id', 'asc')->first();
                    if (!$storage) {
                        //如果没有关联的储位 则存入18000之后的储位
                        $storage = WarehousesStorage::where('warehouse_id', $val->warehouse_id)
                            ->where('container_id', '>=', 18000)
                            ->whereNull('commodity_id')
                            ->orderBy('id', 'asc')->first();
                        $storage->commodity_id =  $val->commodity_id;
                        $storage->save();
                    }

                    /*根据inventory_logs恢复批次数据，按照先进先出原则增减库存数*/
                    //先添加库存
                    $inventoryLogs = InventoryLog::where([
                        'commodityId' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                        'storage_area' => 'stack',
                        'containerId' => $val->container_id
                    ])
                        ->where('addQuantity', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get();

                    foreach ($inventoryLogs as $log) {
                        $storageCommodity = WarehousesStorageCommodity::create([
                            'container_id' => $storage->container_id,
                            'warehouse_id' => $val->warehouse_id,
                            'put_on_at' => $log->created_at->format('Y-m-d H:i:s'),
                            'count' => $log->addQuantity,
                            'source' => $log->changeMethod,
                            'mounted_count' => $log->addQuantity,
                            'commodity_id' => $val->commodity_id,
                            'user_id' => $log->user_id
                        ]);

                        //记录迁移日志

                        $newLog= $log->replicate();
                        $newLog->storage_area = $storageCommodity->id;
                        $newLog->remark = '新仓租储位迁移';
                        $newLog->save();

                        Helper::WriteLog(
                            'rake_trans_records',
                            "addcount : [old_container_id] " . $val->old_container_id . " [new_container_id] " .  $storage->container_id
                                . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $val->count . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                                . " [storage_commodity_id] " .  $storageCommodity->id
                        );
                    }

                    //扣减库存
                    $inventoryLogs = InventoryLog::where([
                        'commodityId' => $val->commodity_id,
                        'warehouse_id' => $val->warehouse_id,
                        'storage_area' => 'stack',
                        'containerId' => $val->container_id
                    ])
                        ->where('deduceQuantity', '>', 0)
                        ->orderBy('id', 'asc')
                        ->get();

                    foreach ($inventoryLogs as $log) {
                        $deduceQuantity = $log->deduceQuantity;
                        $this->deduceCount($deduceQuantity, $val);

                        $newLog= $log->replicate();
                        $newLog->storage_area = $storageCommodity->id;
                        $newLog->remark = '新仓租储位迁移';
                        $newLog->save();
                    }
                }
            }
        });

        echo 'end:'  . date('H:i:s');
    }

    public function deduceCount($deduceQuantity, $val) {

        $storage = WarehousesStorageCommodity::where([
            'warehouse_id' => $val->warehouse_id,
            'commodity_id' => $val->commodity_id,
            // 'container_id' => $val->container_id
        ])
        ->where('count', '>', 0)
        ->orderBy('id','asc')->first();

        $storageCommodity = $storage->count;


        $storage->count = $deduceQuantity > $storageCommodity ? 0 : $storageCommodity - $deduceQuantity;
        $storage->save();

         //是否有剩余 如果有则继续寻找下一批次
         $leftCount = $deduceQuantity  > $storageCommodity ? $deduceQuantity - $storageCommodity : 0;

         if ($leftCount > 0) {
             return $this->deduceCount($leftCount, $val);
         }

         if($storage->container->storageCommidty()->sum('count') == 0) {
            $storage->container->commodity_id = null;
            $storage->container->save();
         }
    }
}
