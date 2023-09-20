<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class WarehousesStorageCommoditiesBacklog extends Model implements Auditable
{
    use SoftDeletes;
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'status',
        'source',
        'source_id',
        'container_id',
        'commodity_id',
        'warehouse_id',
        'batch_id',
        'count',
        'is_location_last_storage',
        'put_on_at',
        'serial_number',
        'warehouses_storages_id',
    ];

    protected $casts = [
        'put_on_at' => 'datetime',
    ];


    public const STATUS_DRAFT = 'draft';
    public const STATUS_CANCEL = 'cancel';
    public const STATUS_CONFIRM = 'confirm';

    public const SOURCE_ORDER = 'outbound'; //订单出库
    public const SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER = 'outbound_rack_commodities_transfer'; // 出库单补货

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function container()
    {
        return $this->belongsTo(WarehousesStorage::class, 'warehouses_storages_id');
    }

    public function batch()
    {
        return $this->belongsTo(WarehousesStorageCommodity::class, 'batch_id');
    }

    public function finish()
    {
        $this->status = self::STATUS_CONFIRM;
        $this->save();
        // 来源批次库存扣减
        $batch = $this->batch;
        $batch->mounted_count -= $this->count;
        $batch->save();

        /**
         * @wuhuaji_notice 下面的逻辑只适用于订单补货
         * 库存转移到流通区
         */
        $container = WarehousesStorage::where([
            'commodity_id' => $this->commodity_id,
            'warehouse_id' => $this->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ])->first();
        if ($container->maxcount < $container->total_mounted_count + $this->count) {
            Helper::writeLog('backlog', "储位容量不足：{$container->id}，{$container->total_mounted_count}，{$this->count}, {$container->maxcount}");
            throw new LogicException("储位容量不足");
//            储位容量不足：545224681356136448，3，7, 0 [] []
        }
        $toBatch = new WarehousesStorageCommodity([
            'container_id' => $container->container_id,
            'put_on_at' => $batch->put_on_at,
            'count' => $this->count,
            'mounted_count' => $this->count,
            'warehouse_id' => $batch->warehouse_id,
            'commodity_id' => $batch->commodity_id,
            'source' => $batch->source,
            'user_id' => $batch->user_id,
            'currency' => $batch->currency,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $toBatch->save();

        $transferLog = new WarehouseStorageTransferLogs([
            'from_warehouses_storages_id' => $this->warehouses_storages_id,
            'to_warehouses_storages_id' => $container->id,
            'from_container_id' => $this->container_id,
            'to_container_id' => $container->container_id,
            'from_storage_area' => Warehouse::AREA_STACK,
            'to_storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $this->warehouse_id,
            'commodity_id' => $this->commodity_id,
            'count' => $this->count,
            'batch_id' => $batch->id,
            'user_id' => $batch->user_id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'source_id' => $this->source_id,
        ]);
        $transferLog->save();
    }

    public function cancel()
    {
        $this->status = self::STATUS_CANCEL;
        $this->save();
        $container = $this->container;
        if ($container->take_batch_time > $this->put_on_at){
            $container->take_batch_time = $this->put_on_at;
            $container->take_batch_id = $this->batch_id;
            $container->save();
        }
    }

    public static function boot()
    {
        parent::boot();

        /**
         * @wuhuaji_notice 创建时似乎不会触发，待查
         */
        self::updated(function (self $model) {
            $model->container->updateLockCount();
        });
    }
}
