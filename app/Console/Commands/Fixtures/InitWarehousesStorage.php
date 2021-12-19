<?php

namespace App\Console\Commands\Fixtures;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use App\WarehouseStorageRake;
use App\WarehouseStorageStack;
use Illuminate\Console\Command;

class InitWarehousesStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'init:warehouses-storage';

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


        \DB::transaction(function () {
             //同步流通区数据
            $res = WarehouseStorageRake::whereNotNull('commodity_id')->orderBy('id', 'asc')->get();
            foreach ($res as $val) {
                \Log::info('val:' . var_export($val->toArray(), true));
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

                    $storageCommodity = WarehousesStorageCommodity::create([
                        'container_id' => $storage->container_id,
                        'warehouse_id' => $val->warehouse_id,
                        'put_on_at' => $val->created_at->format('Y-m-d H:i:s'),
                        'count' => $val->count,
                    ]);
                    Helper::WriteLog(
                        'rake_trans_records',
                        "[old_container_id] " . $val->old_container_id . " [new_container_id] " .  $storage->container_id
                            . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $val->count . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                            . " [storage_commodity_id] " .  $storageCommodity->id
                    );
                }
            }

            //同步密集区数据
            $res = WarehouseStorageStack::whereNotNull('commodity_id')->get();
            foreach ($res as $val) {
                \Log::info('val:' . var_export($val->toArray(), true));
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

                    $storageCommodity = WarehousesStorageCommodity::create([
                        'container_id' => $storage->container_id,
                        'warehouse_id' => $val->warehouse_id,
                        'put_on_at' => $val->created_at->format('Y-m-d H:i:s'),
                        'count' => $val->count,
                    ]);
                    Helper::WriteLog(
                        'stack_trans_records',
                        "[old_container_id] " . $val->old_container_id . " [new_container_id] " .  $storage->container_id
                            . " [commodity_id] " .  $storage->commodity_id . " [count] " .  $val->count . '-' . $storageCommodity->count . " [put_on] " .  $storageCommodity->put_on_at
                            . " [storage_commodity_id] " .  $storageCommodity->id
                    );
                }
            }
        });




        echo 'end:'  . date('H:i:s');
    }
}
