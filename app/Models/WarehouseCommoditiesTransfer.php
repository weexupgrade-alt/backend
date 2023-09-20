<?php

namespace App\Models;


use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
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

    public function logs()
    {
        $warehouseStorageTransferLogs = WarehouseStorageTransferLogs::where('source', $this->source)
            ->where('source_id', $this->source_id)
            ->get();
        return $warehouseStorageTransferLogs;
    }

    public static function generate($order, $orderItem)
    {
        $task = null;
        DB::transaction(function () use ($order, $orderItem, &$task) {
            try {
                $needCount = $orderItem->count - $orderItem->commodity->totalCountByWarehouse($order->warehouse_id, Warehouse::AREA_RACK);
                // 创建任务
                $task = new WarehouseStorageTask([
                    'status' => WarehouseStorageTask::STATUS_STARTING,
                    'source_type' => WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    'source_id' => $order->id,
                    'commodity_id' => $orderItem->commodity_id,
                    'warehouse_id' => $order->warehouse_id,
                    'count' => $needCount,
                    'user_id' => auth('admin')->user()->id,
                ]);
                $task->save();
                WarehousesStorage::generateBacklog(
                    $orderItem->commodity_id,
                    $order->warehouse_id,
                    Warehouse::AREA_STACK,
                    $needCount,
                    $task->id,
                    WarehousesStorageCommoditiesBacklog::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                );
            } catch (\Exception $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
        return $task;
    }


    /**
     * @wuhuaji_notice
     * 如果生成计划时，不精确到批次，这里扣减库存的逻辑就需要修改
     *
     * @wuhuaji_notice 这种内部之间的转移不写出入库日志吧？
     */
    public function finish()
    {
        if ($this->status == self::STATUS_FINISHED) {
            return;
        }
        $logs = $this->logs();
        DB::transaction(function () use ($logs) {
            foreach ($logs as $log) {
                // 转出批次 减去对应的数量
                $fromBatch = WarehousesStorageCommodity::find($log->batch_id);
                $fromBatch->mounted_count -= $log->count;
                $fromBatch->save();
                if ($fromBatch->mounted_count <= 0) {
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
                if ($rackContainer['maxcount'] > $log->count + $rackContainer->storageCommodity()->sum('mounted_count')) {
                    throw new LogicException("流通区储位#" . $rackContainer['container_id'] . "容量不足");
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
