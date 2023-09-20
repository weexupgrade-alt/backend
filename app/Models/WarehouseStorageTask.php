<?php

namespace App\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Traits\HasSnowflakePrimary;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseStorageTask extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    protected $guarded = [];

    public const STATUS_STARTING = 'starting';
    public const STATUS_FINISHED = 'finished';
    public const STATUS_CANCELED = 'canceled';
    public const STATUS_REJECTED = 'rejected';

    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered_put_away';
    public const SOURCE_COMMODITIES_CHANGE_TYPE = 'commodities_change_type';
    public const SOURCE_BULK_COMMODITY_CHANGE_TYPE = 'bulk_commodity_change_type';
    public const SOURCE_STACK_COMMODITIES_TRANSFER = 'stack_commodities_transfer';

    // 手动补货
    public const SOURCE_RACK_COMMODITIES_TRANSFER = 'rack_commodities_transfer';

    // 出库单补货
    public const SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'outbound_rack_commodities_transfer';

    public function log()
    {
        return $this->hasOne(WarehouseStorageTaskLog::class);
    }

    public function backLogs()
    {
        return WarehousesStorageCommoditiesBacklog::where('source_id', $this->id)->get();
    }

    public function finish(){
        if ($this->status != self::STATUS_STARTING){
            throw new LogicException("任务状态不正确，当前状态为： {$this->status}");
        }
        \DB::transaction(function ()  {
            $this->status = self::STATUS_FINISHED;
            $this->save();
            $backlogs = $this->backLogs();
            foreach ($backlogs as $backlog){
                $backlog->finish();
            }
        });
    }

    public static function generate($commodityId, $count, $warehouseId, $sourceId, $source)
    {
        $task = null;
        DB::transaction(function () use ($source, $sourceId, $commodityId, $count, $warehouseId, &$task) {
            try {
                $commodity = Commodity::find($commodityId);
                // 需要转移的数量 = 需求数量 - 已有数量
                $needCount = $count - $commodity->totalCountByWarehouse($warehouseId, Warehouse::AREA_RACK);
                // 创建任务
                $task = new WarehouseStorageTask([
                    'status' => WarehouseStorageTask::STATUS_STARTING,
                    'source_type' => $source,
                    'source_id' => $sourceId,
                    'commodity_id' => $commodityId,
                    'warehouse_id' => $warehouseId,
                    'count' => $needCount,
                    'user_id' => auth('admin')->user()->id,
                ]);
                $task->save();
                WarehousesStorage::generateBacklog(
                    $commodityId,
                    $warehouseId,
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

    public function cancel()
    {
        if ($this->status != self::STATUS_STARTING){
            throw new LogicException("任务状态不正确，当前状态为： {$this->status}");
        }
        \DB::transaction(function ()  {
            $this->status = self::STATUS_CANCELED;
            $this->save();
            $backlogs = $this->backLogs();
            foreach ($backlogs as $backlog){
                $backlog->cancel();
            }
        });
    }
}
