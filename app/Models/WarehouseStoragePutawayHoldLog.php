<?php

namespace App\Models;

use App\Exceptions\LogicException;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Traits\HasSnowflakePrimary;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class WarehouseStoragePutawayHoldLog extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'source_type',
        'orderable_id',
        'orderable_type',
        'admin_id',
        'warehouse_id',
        'container_id',
        'storage_area',
        'commodity_id',
        'count',
        'held_at',
    ];

    public static $rules = [
        'source_type' => 'required|string',
        'orderable_id' => 'nullable|numeric',
        'orderable_type' => 'nullable|string',
        'admin_id' => 'required|numeric',
        'warehouse_id' => 'required|numeric',
        'container_id' => 'required|numeric',
        'storage_area' => 'required|string',
        'commodity_id' => 'required|numeric',
        'count' => 'required|numeric|min:1',
    ];

    /**
     * 构造获取排他锁的查询
     */
    public static function getLockQuery($warehouseId, $containerId, $storageArea)
    {
        return self::query()
                ->where('container_id', $containerId)
                ->where('storage_area', $storageArea)
                ->where('warehouse_id', $warehouseId)
                ->whereNull('released_at');
    }
    /**
     * 创建储位上架排他锁
     */
    public static function holdExclusiveLock(array $data)
    {
        $rules = self::$rules;
        if ($data['isTransport'] == true) {
            // 如果走的转运，那么验证规则要改下
            $rules['commodity_id'] = 'numeric|nullable';
            $rules['count'] = 'numeric|nullable';
        }
        $vali = validator($data, $rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $lock = self::getLockQuery($data['warehouse_id'], $data['container_id'], $data['storage_area'])->first();
        if ($lock) {
            // 除了机器人上架之外，其他上架都是短时一次性的，不能同时进行
            if ($lock->source_type != StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY || $data['source_type'] != StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY) {
                throw new LogicException('已有其他操作正在进行上架，请稍后再试');
            }
            // 检查储位剩余空间是否足够
            $storage = WarehouseStorage::query()
                ->withoutGlobalScope(DataTypeScope::class)
                ->where('warehouse_id', $data['warehouse_id'])
                ->where('container_id', $data['container_id'])
                ->where('storage_area', $data['storage_area'])
                ->first();
            if ($storage->can_count >= ($data['count'] + $lock->count)) {
                $lock->count += $data['count'];
                $lock->save();
            } else {
                throw new LogicException('储位剩余空间不足');
            }
        } else {
            $data['held_at'] = Carbon::now();
            self::create($data);
        }
    }
    /**
     * 释放储位上架排他锁
     */
    public static function releaseExclusiveLock($warehouseId, $containerId, $storageArea, $sourceType)
    {
        $lock = self::getLockQuery($warehouseId, $containerId, $storageArea)->first();
        if ($lock && $lock->source_type == $sourceType) {
            $lock->released_at = Carbon::now();
            $lock->save();
        }
    }
}
