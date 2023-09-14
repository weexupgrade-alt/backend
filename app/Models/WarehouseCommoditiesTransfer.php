<?php

namespace App\Models;


use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Traits\HasSnowflakePrimary;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseCommoditiesTransfer extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $table = 'warehouse_commodities_transfer';
    public const SOURCE_OUTBOUND = 'outbound'; // 出库

    protected $guarded = [];

    public const STATUS_STARTING = 'starting';
    public const STATUS_FINISHED = 'finished';

    public function logs(){
        $warehouseStorageTransferLogs = WarehouseStorageTransferLogs::where('source', $this->source)
            ->where('source_id', $this->source_id)
            ->get();
//        dd($warehouseStorageTransferLogs, WarehouseStorageTransferLogs::all());
        return $warehouseStorageTransferLogs;
    }

    /**
     * 生成补货方案
     * @wuhuaji_notice
     * 这里是否要精确到批次，还尚未完全确认。
     * 如果确认只需要到储位这一级，那么这里的逻辑需要修改
     */
    public static function generate($order, $orderItem){
        $fromContainers = WarehousesStorage::getContainersByArea($orderItem->commodity_id, $order->warehouse_id, Warehouse::AREA_STACK);
        $toContainers = WarehousesStorage::getContainersByArea($orderItem->commodity_id, $order->warehouse_id, Warehouse::AREA_RACK);
        $storageCommodities = WarehousesStorageCommodity::getByContainerIdsOrderByContainerAndPutOnAt(
            $fromContainers->pluck('container_id')->toArray(),
            $order->warehouse_id
        );
        $needCount = $orderItem->count - $orderItem->commodity->totalCountByWarehouse($order->warehouse_id, Warehouse::AREA_RACK);
        $transfer = null;
        DB::transaction(function () use ($toContainers, $needCount, $storageCommodities, $orderItem, $order, &$transfer) {
            try {
                $transferData = [
                    'status' => self::STATUS_STARTING,
                    'warehouse_id' => $order->warehouse_id,
                    'commodity_id' => $orderItem->commodity_id,
                    'user_id' => $order->user_id,
                    'source' => self::SOURCE_OUTBOUND,
                    'source_id' => $order->id,
                    'from_storage_area' => Warehouse::AREA_STACK,
                    'to_storage_area' => Warehouse::AREA_RACK,
                ];

                // 先写 transfer 表
                $transfer = new WarehouseCommoditiesTransfer($transferData);
                $transfer->save();

                foreach ($storageCommodities as $storageCommodity){
                    // 当前批次库存
                    $storageCommodityCount = $storageCommodity->mounted_count;

                    if ($needCount >= $storageCommodityCount) {
                        $currentDeduceCount = $storageCommodityCount;
                    } else {
                        $currentDeduceCount = $needCount;
                    }

                    $log = new WarehouseStorageTransferLogs(array_merge([
                        'from_container_id' => $storageCommodity->container_id,
                        'to_container_id' => $toContainers->first()->container_id,
                        'count' => $currentDeduceCount,
                        'batch_id' => $storageCommodity->id,
                    ], $transferData));
                    $log->save();

                    $needCount -= $currentDeduceCount;
                    if ($needCount <= 0){
                        break;
                    }
                }
            } catch (\Exception $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
        return $transfer;
    }

    /**
     * @wuhuaji_notice
     * 如果生成计划时，不精确到批次，这里扣减库存的逻辑就需要修改
     *
     * @wuhuaji_notice 这种内部之间的转移不写出入库日志吧？
     */
    public function finish(){
        if ($this->status == self::STATUS_FINISHED){
            return ;
        }
        $logs = $this->logs();
        DB::transaction(function () use ($logs) {
            foreach ($logs as $log){
                // 转出批次 减去对应的数量
                $fromBatch = WarehousesStorageCommodity::find($log->batch_id);
                $fromBatch->mounted_count -= $log->count;
                $fromBatch->save();
                if ($fromBatch->mounted_count <= 0){
                    $fromBatch->tryRelease();
                    $fromBatch->container->tryRelease();
                }
                $rackContainer = WarehousesStorage::where([
                    'warehouse_id' => $log->warehouse_id,
                    'container_id' => $log->to_container_id,
                    'commodity_id' => $log->commodity_id,
                    'storage_area' => Warehouse::AREA_RACK,
                ])->first();

                // 判断最大容量是否超出
                if ($rackContainer['maxcount'] > $log->count + $rackContainer->storageCommodity()->sum('mounted_count')){
                    throw new LogicException("流通区储位#". $rackContainer['container_id'] . "容量不足");
                }

                $toBatch = new WarehousesStorageCommodity([
                    'container_id' => $rackContainer->container_id,
                    'put_on_at' => $fromBatch->put_on_at,
                    'count' => $log->count,
                    'mounted_count' => $log->count,
                    'warehouse_id' => $fromBatch->warehouse_id,
                    'commodity_id' => $fromBatch->commodity_id,
                    'source' => $fromBatch->source,
                    'user_id' => $fromBatch->user_id,
                    'currency' => $fromBatch->currency,
                    'storage_area' => Warehouse::AREA_RACK,
                ]);
                $toBatch->save();
                $log->status = self::STATUS_FINISHED;
                $log->save();
            }
            $this->status = self::STATUS_FINISHED;
            $this->save();
        });
    }
}
