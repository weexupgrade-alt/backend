<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd;

use App\BulkWarehouseStorage;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\Services\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StorageAreaFixCommand extends Command
{
    protected $signature = 'ones:commodity-merge-end:storage-area-fix';

    protected $description = '初始化脚本之后，会有一些流通区发货区域需要重新占据个储位，在此脚本中完成';

    public function handle()
    {
        DB::transaction(function () {

            // 首先查询所有的 流通区发货区域，假定所有流通区发货区域都有问题
            $query = WarehouseCommoditiesArea::query()
                ->where('storage_area', Warehouse::AREA_RACK)
                ->get();

            $bar = $this->output->createProgressBar($query->count());

            $num = 0;
            $query->each(function ($area) use (&$bar, &$num) {
                $bar->advance();
                // 查看是否没有流通区储位占用
                $storage = WarehouseStorage::query()
                    ->where([
                        'commodity_id' => $area->commodity_id,
                        'warehouse_id' => $area->warehouse_id,
                    ])
                    ->get();

                // 被删除的也查出来
                $storageCommodity = WarehouseStorageBoxCommodity::query()
                    ->withTrashed()
                    ->where([
                        'warehouse_id' => $area->warehouse_id,
                        'commodity_id' => $area->commodity_id,
                    ])->get();

                // 如果一个储位都没占用，那么正常流通区发货也没问题，跳过
                if (!$storage->first()) {
                    return;
                }

                // 如果有流通区占用，那么就跳过
                if ($storage->where('storage_area', Warehouse::AREA_RACK)->first()) {
                    return;
                }

                // 剩下的情况就是要处理的， 流通区发货，有密集区储位，但是没有流通区储位
                // 这里要先看下，如果历史上此产品都没占据过流通区，那么这里就是初始化的问题， 改正发货区域为密集区
                if (!$storageCommodity->where('storage_area', Warehouse::AREA_RACK)->first()) {
                    Helper::writeLog('commodity-merge-end-occupy-rack-command', '发货区域是流通区，没有流通区储位，并且历史没有占据过流通区储位，修改发货区域为密集区，区域ID：' . $area->id . '；产品ID：' . $area->commodity_id . '；仓库id：' . $area->warehouse_id);
                    // 如果没有占据过流通区，那么修改发货区域，跳过
                    $area->storage_area = Warehouse::AREA_STACK;
                    $area->save();
                    return;
                }

                // 接下来就是流通区发货，但是没有流通区储位，那么在这里要占据一个流通区储位，来修复数据链条
                $num++;
                // 记录一下情况的发生
                Helper::writeLog('commodity-merge-end-occupy-rack-command', '发货区域是流通区，有密集区储位，但是没有占据流通区储位，区域ID：' . $area->id . '；产品ID：' . $area->commodity_id . '；仓库id：' . $area->warehouse_id);
                // 找到这个储位之前的最大上架批次，作为占据储位后的最大容量
                $maxCountBoxCommodity = WarehouseStorageBoxCommodity::query()
                    ->where([
                        'warehouse_id' => $area->warehouse_id,
                        'commodity_id' => $area->commodity_id,
                    ])
                    ->orderByDesc('count')
                    ->first();

                // 通过零星上架 0个产品的形式，去占据一个流通区
                // 首先去拿取一个推荐储位
                $warehouseId = $area->warehouse_id;
                $commodityId = $area->commodity_id;
                $commodity = Commodity::query()->find($area->commodity_id);

                // 拿取一个新的储位
                $newStorage = WarehouseStorage::query()
                    ->whereNull('commodity_id')
                    ->where('warehouse_id', $warehouseId)
                    ->where('storage_area', $area->storage_area)
                    ->whereIn('allow_type', ['all', 'putaway'])
                    ->orderByRaw("CAST(container_id AS BIGINT) ASC")
                    ->first();

                // 根据新的储位来进行一个上架操作
                $now = now();
                // 首先创建批次记录
                $storageBatch = new PutawayWarehouseStorageBatch();
                $storageBatch->user_id = $commodity->user_id;
                $storageBatch->warehouse_id = $warehouseId;
                $storageBatch->source = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
                $storageBatch->source_id = $commodity->id;
                $storageBatch->put_at = $now;
                $storageBatch->save();

                // 开始占据储位
                $newStorage->is_transport = false;
                $newStorage->commodity_id = $commodityId;
                $newStorage->user_id = $commodity->user_id;
                $newStorage->data_type = 'commodity';
                $newStorage->save();

                // 创建储位历史
                $newStorage->histories()->create([
                    'user_id' => $storageBatch->user_id,
                    'type' => WarehouseStorage::TYPE_BOX,
                    'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                    'held_at' => $now,
                    // 最后扣费时间 null
                    'last_paid_at' => null,
                    'next_paid_at' => $now,
                ]);

                // 设置储位最大容量
                $newStorage->setMaxCount($maxCountBoxCommodity->count);

                /**
                 * 创建对应的箱子数据
                 */
                $storageBox = $newStorage->createOrFindStorageBox(true);

                // 创建对应的批次（箱子商品）数据
                $storageCommodity = WarehouseStorageBoxCommodity::create([
                    'storage_area' => $area->storage_area,
                    'container_id' => $newStorage->container_id,
                    'mounted_count' => 0,
                    'put_on_at' => $now,
                    'warehouse_id' => $newStorage->warehouse_id,
                    'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                    'count' => 0,
                    'commodity_id' => $commodityId,
                    // 这里应该有问题， storageBox 对应的表没有 user_id 字段，应该取储位的 user_id
                    'user_id' => $newStorage->user_id,
                    'box_id' => $storageBox->id,
                    'storage_batch_id' => $storageBatch->id,
                    'next_paid_at' => $now,
                ]);

                // 更新批次id 和 上架时间
                $newStorage->take_batch_id = $storageCommodity->id;
                $newStorage->take_batch_time = $storageCommodity->put_on_at;
                $newStorage->save();

                Helper::writeLog('commodity-merge-end-occupy-rack-command', '区域ID：' . $area->id . '；产品ID：' . $area->commodity_id . '；仓库id：' . $area->warehouse_id . '；处理完毕，新占据的储位为：' . $newStorage->id);
            });
            echo PHP_EOL;
            Helper::writeLog('commodity-merge-end-occupy-rack-command', '已经处理了:' . $num . ' 个情况');
            $this->info('已经处理了:' . $num . ' 个情况');
        });
    }
}
