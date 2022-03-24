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
        if (!$user_id) {
            echo "没有传入用户id";
            return;
        }

        \DB::transaction(function () use ($user_id) {
            //同步流通区数据 查找流通区未释放的储位
            $res = WarehouseStorageRake::whereNotNull('commodity_id')
                ->whereHas('commodity', function (Builder $query) use ($user_id) {
                    $query->where('user_id', $user_id);
                })
                ->orderBy('id', 'asc')->get();

            foreach ($res as $val) {
                //查找warehousesStorage是否有数据
                if ($val->count != NULL) {
                    $storage = $this->holdStorage($val, 'rack');
                    $inventoryLogs = $this->getInvtoryLog($val, 'rack');
                    foreach ($inventoryLogs as $log) {
                        $this->changeStorageCount($log, $storage, $val);
                    }
                }
            }

            //同步密集区数据
            $res = WarehouseStorageStack::whereNotNull('commodity_id')
                ->whereHas('commodity', function (Builder $query) use ($user_id) {
                    $query->where('user_id', $user_id);
                })->get();

            foreach ($res as $val) {
                //查找warehousesStorage是否有数据
                if ($val->count != NULL) {
                    $storage = $this->holdStorage($val, 'stack');
                    $inventoryLogs = $this->getInvtoryLog($val, 'stack');
                    foreach ($inventoryLogs as $log) {
                        $this->changeStorageCount($log, $storage, $val);
                    }
                }
            }
        });

        echo 'end:'  . date('H:i:s');
    }

    public function deduceCount($deduceQuantity, $val)
    {

        $storage = WarehousesStorageCommodity::where([
            'warehouse_id' => $val->warehouse_id,
            'commodity_id' => $val->commodity_id,
            // 'container_id' => $val->container_id
        ])
            ->where('count', '>', 0)
            ->orderBy('id', 'asc')
            ->first();

        if (!$storage) {
            return;
        }
        $storageCommodity = $storage->count;


        $storage->count = $deduceQuantity > $storageCommodity ? 0 : $storageCommodity - $deduceQuantity;
        $storage->save();

        //是否有剩余 如果有则继续寻找下一批次
        $leftCount = $deduceQuantity  > $storageCommodity ? $deduceQuantity - $storageCommodity : 0;

        if ($leftCount > 0) {
            return $this->deduceCount($leftCount, $val);
        }

        if ($storage->container->storageCommidty()->sum('count') == 0) {
            $storage->container->commodity_id = null;
            $storage->container->save();
        }
    }


    public function holdStorage($val, $type)
    {

        $storage = WarehousesStorage::where([
            'commodity_id' => $val->commodity_id,
            'warehouse_id' => $val->warehouse_id,
        ])->orderBy('id', 'asc')->first();
        if (!$storage) {
            //如果没有关联的储位 则存入18000之后的储位
            $query = WarehousesStorage::where('warehouse_id', $val->warehouse_id)
                ->whereNull('commodity_id');
            if ($type == 'rack') {
                $query->where('container_id',  $val->container_id);
            }

            if ($type == 'stack') {
                $query->where('container_id', '>=', 18000);
            }
            $storage = $query->orderBy('id', 'asc')->first();
            $storage->commodity_id =  $val->commodity_id;
            $storage->save();
        }

        return $storage;
    }

    /*
        根据inventory_logs恢复批次数据，按照先进先出原则增减库存数
        查找最后一次afterQuantity为0及以后的日志
        addQuantity>0的为入库
        deduceQuantity>0的为出库
    */
    public function getInvtoryLog($val, $type)
    {
        //查找最近一条afterQuantity为0的数据
        $logId = InventoryLog::where([
            'commodityId' => $val->commodity_id,
            'warehouse_id' => $val->warehouse_id,
            'storage_area' => 'rack',
            'containerId' => $val->container_id,
            'afterQuantity' => 0
        ])->orderBy('id', 'desc')->value('id');

        //
        $query =  InventoryLog::where([
            'commodityId' => $val->commodity_id,
            'warehouse_id' => $val->warehouse_id,
            'storage_area' => $type,
            'containerId' => $val->container_id
        ]);

        if ($logId) {
            $query->where('id', '>', $logId);
        }

        return $query->orderBy('id', 'asc')->get();
    }


    public function  changeStorageCount($log, $storage, $val)
    {
        $newLog = $log->replicate();
        //入库添加库存
        if ($log->addQuantity > 0) {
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

            $newLog->storage_area = $storageCommodity->id;

            Helper::WriteLog(
                'rake_trans_records',
                "addcount : [old_container_id] " . $val->old_container_id . " [new_container_id] " .  $storage->container_id
                    . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $val->count . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                    . " [storage_commodity_id] " .  $storageCommodity->id
            );
        }

        //出库扣减库存
        if ($log->deduceQuantity > 0) {
            $this->deduceCount($log->deduceQuantity, $val);
        }
        $newLog->remark = '新仓租储位迁移';
        $newLog->save();
    }
}
