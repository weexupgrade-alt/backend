<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\Business\Inventory\StorageManager\PutAwayValidateManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Internal\Notify\Feishu;
use App\Traits\HasSnowflakePrimary;
use Carbon\Carbon;
use App\Helper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\WarehouseStorage
 *
 * @property int $maxcount 最大存放数量
 * @property string $storage_area 储位区域：流通区|密集区
 * @property bool $for_shipping
 * @property Commodity $commodity
 * @property Collection $storageCommodity
 * @property int|null $count
 * @property int|null $take_batch_id
 * @property string|null $take_batch_time
 * @property Collection $backlogs
 * @property Collection $storageBoxes
 * @property int $id
 * @property string $container_id 储位编号
 * @property int $warehouse_id 仓库id
 * @property int|null $commodity_id 产品id
 * @property int|null $user_id 用户id
 * @property string|null $type 类型，box（装箱批次），truck（卡车批次），transport_box（整装箱转运批次），transport_truck（整卡车转运批次）
 * @property string|null $source 来源，return_plan_entry（退仓计划），bulk_warehouse_entry（大宗头程上架），from_commodity（小包转大宗），scattered-put-away（零星上架）
 * @property string|null $release_at 释放时间
 * @property bool|null $is_full 是否放满
 * @property int|null $lock_count 锁定数量
 * @property int|null $numeric_container_id 数字储位编号
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $letter_container_id 字母前缀储位编号
 * @property string $container_type 储位类型：default 和区域保持一致，tray 卡板区
 * @property bool $is_transport 是否转运储位
 * @property string $allow_type 允许的操作类型:all/全部,putaway/上架,outbound/下架
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int $layer 储位对应层级
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read mixed $can_count
 * @property-read string $join_container_id
 * @property-read mixed $total_mounted_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageHistory[] $histories
 * @property-read int|null $histories_count
 * @property-read int|null $storage_boxes_count
 * @property-read int|null $storage_commodity_count
 * @property-read \App\Warehouse $warehouse
 */
class WarehouseStorage extends Storage implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    // 设置表名
    //protected $table = 'warehouses_storages';

    // 小包储位类型：box：普通储位，非转运
    public const TYPE_BOX = 'box';
    // 以下三个类型暂时用不上， 和大宗保持一致先放在这里
    // 卡车批次
    public const TYPE_TRUCK = 'truck';
    // 整装箱转运批次
    public const TYPE_TRANSPORT_BOX = 'transport_box';
    // 整卡车转运批次
    public const TYPE_TRANSPORT_TRUCK = 'transport_truck';

    public const AVAILABLE_STATUS_OCCUPY = 'occupy'; // 储位被占据
    public const AVAILABLE_STATUS_NOT_OCCUPY = 'not_occupy'; // 储位未被占据

    public const CAPACITY_STATUS_FULL = 'full'; // 储位已满
    public const CAPACITY_STATUS_NOT_FULL = 'not_full'; // 没有装满
    public const CAPACITY_STATUS_EMPTY = 'empty'; // 储位为空
    public const CAPACITY_STATUS_OVERSHOOT = 'overshoot'; // 储位超放

    // 退仓计划占用储位
    public const SOURCE_RETURN_PLAN_ENTRY = 'return_plan_entry';
    // 大宗头程上架占用储位
    public const SOURCE_WAREHOUSE_ENTRY = 'bulk_warehouse_entry';
    // 小包转大宗占用储位
    public const SOURCE_FROM_COMMODITY = 'from_commodity';
    // 零星上架
    public const SOURCE_SCATTERED_PUT_AWAY = 'scattered-put-away';
    // 大宗弃置
    public const SOURCE_BULK_COMMODITY_DISCARD = 'bulk-commodity-discard';
    // 大宗退仓入库删除
    public const SOURCE_RETURN_PLAN_DELETE = 'return-plan-delete';
    // 退仓入库异常货物
    public const CHANGE_METHOD_RETURN_PLAN_ERROR = 'return-plan-error';
    //退仓入库异常货物认领
    public const CHANGE_METHOD_RETURN_PLAN_ERROR_CLAIM = 'error-commodity-matched';

    // 允许的操作方式
    public const ALLOW_TYPE_ALL = 'all';
    public const ALLOW_TYPE_PUTAWAY = 'putaway';
    public const ALLOW_TYPE_OUTBOUND = 'outbound';

    public const REDIS_LOCK_OCCUPY_RELEASE_NAME = 'redis_lock_occupy_release_storage_id_%s';

    public static function lockStorageOccupyRelease($id)
    {
        $key = vsprintf(self::REDIS_LOCK_OCCUPY_RELEASE_NAME, [$id]);
        $lock = Cache::get($key);
        if ($lock) {
            throw new LogicException(Helper::trans('warehouse-storage.lock-storage-occupy-release.storage-occupied'));
        }
        Cache::put($lock, 1, 5);
    }

    protected $fillable = [
        'id',
        'container_id',
        'warehouse_id',
        'commodity_id',
        'user_id',
        'type',
        'source',
        'storage_area',
        'release_at',
        'maxcount',
        'is_full',
        'lock_count',
        'take_batch_id',
        'take_batch_time',
        'numeric_container_id',
        'created_at',
        'updated_at',
        'deleted_at',
        'letter_container_id',
        'container_type',
        'allow_type',
        'is_transport',
        'layer',
    ];

    protected $appends = [
        'total_mounted_count',
        'join_container_id',
        'can_count',
    ];

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'name' => 'user_id',
                'label' => 'user_id',
            ],
            [
                'type' => 'tag',
                'label' => 'filter.SKU',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => Helper::trans('warehouse-storage.get-filters.storage-id'),
                'name' => 'container_id',
                'validations' => [
                    'isAlphanumeric' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'tracking_no',
                'name' => 'tracking',
                'validations' => [
                    'isAlphanumericDashSpace' => true
                ]
            ],
        ];
    }

    // 出库来源
    // 小转大，大宗头程，退仓扫描，零星上架，卡车批次
    // 头程，零星，退件
    public static function outboundOrderBySource()
    {
        return [
            static::SOURCE_FROM_COMMODITY,
            static::SOURCE_WAREHOUSE_ENTRY,
            static::SOURCE_RETURN_PLAN_ENTRY,
            static::SOURCE_SCATTERED_PUT_AWAY,
            //加入小包的来源
            InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            InventoryLog::CHANGE_METHOD_RETURN_ORDER,
        ];
    }

    // @codingStandardsIgnoreStart
    public function getAvailableStatusName()
    {
        return [
            self::AVAILABLE_STATUS_OCCUPY => '储位被占据',
            self::AVAILABLE_STATUS_NOT_OCCUPY => '储位未被占据',
        ];
    }

    public function getCapacityStatusName()
    {
        return [
            self::CAPACITY_STATUS_FULL => '储位已满',
            self::CAPACITY_STATUS_NOT_FULL => '储位未满',
            self::CAPACITY_STATUS_EMPTY => '储位为空',
            self::CAPACITY_STATUS_OVERSHOOT => '储位超放',
        ];
    }
    // @codingStandardsIgnoreEnd

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // , 请求批次uuid,操作人名称，操作人角色名
        return [
            sprintf("%s-%s-%s", $this->warehouse_id, $this->storage_area, $this->container_id),//仓库id-区域-储位号
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function histories()
    {
        return $this->hasMany(WarehouseStorageHistory::class, 'container_id', 'id');
    }

    public function currentHistory()
    {
        $histories = $this->histories()->whereNull('released_at')->get();

        if (count($histories) == 0) {
            // @codingStandardsIgnoreLine
            $content = '【小包储位】' . $this->id . '；操作储位时找不到该储位历史记录';
            Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_ERROR, [
                Feishu::TAG_STORAGE,
            ]);
            throw new InventoryException(Helper::trans('warehouse-storage.current-history.history-not-found', ['id' => $this->id]));
        }

        if (count($histories) > 1) {
            // @codingStandardsIgnoreLine
            $content = '【小包储位】' . $this->id . '；操作储位时发现储位未释放的历史记录不止1条';
            Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_ERROR, [
                Feishu::TAG_STORAGE,
            ]);
            throw new InventoryException(Helper::trans('warehouse-storage.current-history.multiple-histories', ['id' => $this->id]));
        }

        return array_first($histories);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function boxes()
    {
        return $this->hasMany(ReturnPlanEntryBox::class, 'container_id', 'container_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function storageBoxes()
    {
        return $this->hasMany(WarehouseStorageBox::class, 'container_id', 'id')->orderBy('id', 'desc');
    }


    /**
     * 储位当前容量状态
     * @return string 容量状态：full 储位已满， not_full 储位未满， empty 储位为空
     */
    public function getCapacityStatus(): string
    {
        //转运储位直接判断
        if ($this->is_transport) {
            return $this->is_full ? self::CAPACITY_STATUS_FULL : self::CAPACITY_STATUS_NOT_FULL;
        }
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        $residue = $maxcount - $totalMountedCount;

        if ($totalMountedCount == 0 && $maxcount == 0) {
            // 同时都为0，这返回储位为空
            return self::CAPACITY_STATUS_EMPTY;
        }
        if ($residue > 0) {
            // 未满
            return self::CAPACITY_STATUS_NOT_FULL;
        }
        if ($residue == 0) {
            // 已满
            return self::CAPACITY_STATUS_FULL;
        }
        return self::CAPACITY_STATUS_OVERSHOOT;
    }

    /**
     * 获取储位可继续存放数量
     * @return int
     */
    public function getStashCount(): int
    {
        // 如果是转运储位则根据 是否放满来判断可以继续存放的数量
        if ($this->is_transport) {
            return !$this->is_full ? 1 : 0;
        }
        // 拿取自身最大容量
        $maxcount = $this->maxcount;
        // 获取对应批次占据的数量
        $totalMountedCount = $this->total_mounted_count;
        return $maxcount - $totalMountedCount >= 0 ? $maxcount - $totalMountedCount : 0;
    }

    /**
     * 查看储位是否未满
     * @return bool true 储位未满，  false 储位已满
     */
    public function isNotFull(): bool
    {
        return in_array($this->getCapacityStatus(), [
            self::CAPACITY_STATUS_NOT_FULL,
            self::CAPACITY_STATUS_EMPTY,
        ]);
    }

    /**
     * 设置储位最大发货数量
     * @param int $count
     * @return void
     */
    public function setMaxCount(int $count): void
    {
        $this->maxcount = $count;
        $this->save();
    }

    public function storageCommodity()
    {
        return $this->hasMany(WarehouseStorageBoxCommodity::class, 'container_id', 'container_id')
            ->where('warehouse_id', $this->warehouse_id)
            ->where('storage_area', $this->storage_area)
            ->orderBy("put_on_at", "asc");
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function commodity()
    {
        return $this->belongsTo(Commodity::class, 'commodity_id');
    }

    public function getCanCountAttribute()
    {
        return $this->getStashCount();
    }

    public function exclusiveLock()
    {
        // 仅查询机器人上架时产生的排他锁
        return WarehouseStoragePutawayHoldLog::query()
            ->where('source_type', StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY)
            ->where('warehouse_id', $this->warehouse_id)
            ->where('container_id', $this->container_id)
            ->where('storage_area', $this->storage_area)
            ->whereNull('released_at');
    }

    /**
     * 检查是否有(机器人上架)排他锁
     */
    public function isLocked()
    {
        return $this->exclusiveLock()->count() > 0;
    }


    /**
     * 仓库管理人员传递的储位上架数据，进行一个数据合理性的判断
     * @param $shelvesData
     * @param $warehouseId
     * @param $isTransport
     * @return void
     * @throws InventoryException
     */
    public static function tryHoldJudge($shelvesData, $warehouseId, $isTransport = false)
    {
        $validateManager = new PutAwayValidateManager($shelvesData, $warehouseId, $isTransport);
        $validateManager->validateMain();
    }

    /**
     * 原大宗WarehouseStorage::class 的newTryHold合并进此方法
     *  储位占用
     * @param $commodityId
     * @param $warehouseId
     * @param $count
     * @param $containerId
     * @param $storageArea
     * @param $containerType
     * @param $isTransport
     * @throws InventoryException
     * @throws LogicException
     */
    public static function tryHold($commodityId, $warehouseId, $count = 0, $containerId = null, $storageArea = null, $containerType = null, $isTransport = false, $userId = null)
    {
        $isNewStorage = false;
        if ($count == 0) {
            throw new InventoryException(Helper::trans('warehouse-storage.try-hold.zero-items'));
        }

        if (is_null($storageArea)) {
            throw new InventoryException(Helper::trans('warehouse-storage.try-hold.missing-area'));
        }

        // 拿取需要上架的储位
        $container = self::query()
            ->where('container_id', $containerId)
            ->where('storage_area', $storageArea)
            ->where('warehouse_id', $warehouseId)
            ->where('container_type', $containerType)
            ->whereIn('allow_type', ['all', 'putaway'])
            ->orderBy('id', 'desc')
            ->first();

        if (is_null($container)) {
            throw new InventoryException(Helper::trans('warehouse-storage.try-hold.storage-not-found'));
        }

        if (is_null($container->commodity_id)) {
            // 占据储位， 检查锁
            self::lockStorageOccupyRelease($container->id);
            $isNewStorage = true;
        }

        $container->is_transport = $isTransport;
        $container->commodity_id = $commodityId;
        $container->user_id = $userId;
        $container->save();

        return [$container, $isNewStorage];
    }

    public function tryRelease($from = null)
    {
        Helper::writeLog('storage_release', 'try to release storage');
        Helper::writeLog('storage_release', $this->toArray());
        Helper::writeLog('storage_release', $from);

        if ($this->storageCommodity()->sum('mounted_count') > 0) {
            return;
        }

        // 当前仅机器人上架时，锁定储位不释放
        // 若存在上架中的储位排他锁，不释放
        if ($this->isLocked()) {
            return;
        }

        // 之所以加上 user_id !== null，是因为储位3.0拆分时，没有填充这个字段，如果后面确定不会出现这种情况，可以去掉
        if ($this->currentHistory()->user_id != $this->user_id && $this->user_id !== null) {
            Helper::writeLog('storage_release', "储位历史记录当前占用用户与储位占用用户不一致, {$this->currentHistory()->user_id} != {$this->user_id}");
            throw new InventoryException(Helper::trans('warehouse-storage.try-release.user-mismatch', ['id' => $this->currentHistory()->id]));
        }

        $commodityId = $this->commodity_id;
        $isTransport = $this->is_transport;

        // 如果是流通区，且存在未释放的密集区储位，不释放
        // 但是在转移的情况下，即使存在密集区储位，也应当释放
        if ($this->storage_area == Warehouse::AREA_RACK && !in_array($from, [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER])) {
            $exists = WarehouseStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $this->commodity_id)
                ->exists();
            if ($exists) {
                return;
            }
        }

        // 是否可以释放，检查锁
        self::lockStorageOccupyRelease($this->id);

        $this->user_id = null;
        $this->source = null;
        $this->take_batch_id = null;
        $this->take_batch_time = null;
        $this->is_transport = false; // 去掉转运标识
        $this->commodity_id = null;
        $this->maxcount = 0;
        $this->save();

        // 在这里释放储位对应箱子
        if (empty($this->storageBoxes)) {
            // 没拿到箱子说明是意外情况，记录！调查！查！
            // @codingStandardsIgnoreLine
            $content = '释放储位箱子不存在，储位信息：' . json_encode($this->getAttributes());
            Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_ERROR, [
                Feishu::TAG_STORAGE,
            ]);
                throw new LogicException(Helper::trans('warehouse-storage.try-release.box-not-found'));
        }
        $this->storageBoxes->each(function ($box) {
            $box->tryRelease();
        });
        // 如果有箱子还未释放，不释放储位
        if ($this->storageBoxes()->count() > 0) {
            Helper::writeLog('storage_release', "box Count: {$this->storageBoxes()->count()}, return ");
            return;
        }

        // 在这里释放储位对应的储位历史
        $this->currentHistory()->update([
            'released_at' => Carbon::now(),
        ]);

        // 反过来，如果当前为释放密集区，释放完成后，要看一下，对应的流通区空了，那么释放掉
        // 但是需要例外： 补货的情况下，也许流通区是空的了，然后补货可能会把密集区库存释放掉，从而释放密集区储位。
        // 如果这时候再释放流通区储位，则库存无法安放，抛出异常。 所以下面需要排除补货的情况
        // 从密集区跨区域转移到流通区，也不能释放，否则库存无法安放
        if (
            $isTransport == false && $commodityId && $this->storage_area == Warehouse::AREA_STACK && !in_array($from, [
                WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
                WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            ])
        ) {
            $containerRack = WarehouseStorage::where('warehouse_id', $this->warehouse_id)
                ->where('storage_area', Warehouse::AREA_RACK)
                ->where('commodity_id', $commodityId)
                ->first();
            Helper::writeLog('storage_release', [
                'is_transport' => $this->is_transport,
                'containerRack' => $containerRack,
                'commodityId' => $commodityId,
                'warehouseId' => $this->warehouse_id,
            ]);
            if ($containerRack && $containerRack->getTotalMountedCountAttribute() == 0) {
                $containerRack->tryRelease();
            }
        }
    }

    /**
     * 新占据一个储位的时候，创建一个箱子并且返回
     * @return WarehouseStorageBox
     */
    public function createOrFindStorageBox($isNewStorage)
    {
        // 首先判断需要创建箱子还是查找已有箱子
        if ($isNewStorage) {
            // 创建箱子, 需要用到的参数 储位表都有，开始创建对应箱子
            $model = new WarehouseStorageBox();
            $model->container_id = $this->id;
            $model->storage_area = $this->storage_area;
            $model->tracking_no = 'commodity-' . $this->commodity_id;
            $model->save();
        } else {
            // 查找对应箱子
            $model = WarehouseStorageBox::query()->where('container_id', $this->id)->orderBy('id', 'desc')->first();
            if (empty($model)) {
                // @codingStandardsIgnoreLine
                $content = '小包上架获取储位箱子出错！没找到箱子，储位数据为：' . json_encode($this->getAttributes());
                Feishu::sendNotifyText(Helper::sendNorm($this, $content), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
                throw new LogicException(Helper::trans('warehouse-storage.create-or-find-storage-box.box-error'));
            }
        }

        return $model;
    }

    public function createWarehouseStorageCommodity($count, $changeMethod, $storageArea, $storageBox, $storageBatch, $now, $commodityId, $putOnAt = null, $nextPaidAt = null)
    {
        if ($count == 0) {
            throw new LogicException(Helper::trans('warehouse-storage.create-warehouse-storage-commodity.zero-items'));
        }

        return WarehouseStorageBoxCommodity::create([
            'storage_area' => $storageArea,
            'container_id' => $this->container_id,
            'mounted_count' => $count,
            'put_on_at' => $putOnAt == null ? $now : $putOnAt,
            'warehouse_id' => $this->warehouse_id,
            'source' => $changeMethod,
            'count' => $count,
            'commodity_id' => $commodityId,
            // 这里应该有问题， storageBox 对应的表没有 user_id 字段，应该取储位的 user_id
            'user_id' => $storageBox->container->user_id,
            'box_id' => $storageBox->id,
            'storage_batch_id' => $storageBatch->id,
            'next_paid_at' => $nextPaidAt,
        ]);
    }


    /**
     * 统计出该储位下，商品有哪些类型的下架任务，以及数量
     * 整理组合成字符串，供补货时抛出异常使用
     * @return string
     */
    public function backlogTypeAndCountToMsg($barCode)
    {
        $backlogBySource = $this->backlogs->groupBy(['source', 'source_id']);
        $messageArr = [];
        $orderSources = [WarehouseStorageCommodityBacklog::SOURCE_ORDER, WarehouseStorageCommodityBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER];
        foreach ($orderSources as $val) {
            if (isset($backlogBySource[$val])) {
                $orders = $backlogBySource[$val];
                $orderIds = OutboundOrder::select('orderId')
                    ->whereIn('id', $orders->keys())->pluck('orderId')
                    ->implode(", ");
                $messageArr[] = ".商品：{$barCode} 已经被 {$orderIds} 锁定，请先完成这些订单";
                // 看是否有订单之外的 其他下架任务
                unset($backlogBySource[$val]);
            }
        }
        if (count($backlogBySource) > 0) {
            $messageArr[] = ".商品：{$barCode} 有未完成的待办任务，请完成后再操作";
        }
        $message = '';
        foreach ($messageArr as $key => $value) {
            $message .= ($key + 1) . $value . "\n";
        }
        return $message;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.warehouse-storages.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();

        self::observe(UserDisableObserver::class);

        self::updating(function (WarehouseStorage $container) {
            if (!$container->is_transport) {
                // 转运储位不进行这个判断
                if ($container->maxcount < $container->getTotalMountedCountAttribute()) {
                    $message = "储位：{$container->id},container_id: {$container->container_id} 库存大于最大容量,
                库存:{$container->getTotalMountedCountAttribute()}, 最大容量: {$container->maxcount}
                已阻止入库";
                    Helper::writeLog('container', $message);
                    Feishu::sendNotifyText($message, Feishu::LEVEL_WARN, [
                        Feishu::TAG_STORAGE,
                    ]);
                    throw new InventoryException(Helper::trans('warehouse-storage.boot.capacity-exceeded', ['containerId' => $container->container_id]));
                }
            }
        });
    }


    /**
     * 获得商品转移推荐储位
     * 返回数组
     */
    public static function getCommodityTransferContainer($commodityId, $warehouseId, $storageArea, $fromContainer, $type)
    {
        Helper::writeLog('transfer', "start:");
        Helper::writeLog('transfer', "commodity: $commodityId,
            warehouse: $warehouseId, storageArea: $storageArea ");
        Helper::writeLog('transfer', $fromContainer);
        $count = $fromContainer->total_mounted_count;
        if ($count == 0) {
            Helper::writeLog('transfer', "count is 0");
            $commodity = Commodity::find($commodityId);
            throw new InventoryException(Helper::trans('warehouse-storage.get-commodity-transfer-container.zero-stock', ['barCode' => $commodity->barCode]));
        }
        $recommendContainers = [];
        // 流通区推荐一个，可以放下当前库存的储位
        if ($storageArea == Warehouse::AREA_RACK) {
            $container = null;
            // 如果是跨区域转移到流通区，那么先看该商品有无占据流通区储位
            if (in_array($type, [WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER])) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('commodity_id', $commodityId)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            if (!$container) {
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_RACK)
                    ->where('commodity_id', null)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                    ->orderBy('container_id', 'asc')
                    ->first();
            }
            Helper::writeLog('transfer', "get container");
            Helper::writeLog('transfer', $container);
            if (!$container) {
                throw new LogicException(Helper::trans('warehouse-storage.get-commodity-transfer-container.no-available-storage'));
            }
            $recommendContainers[] = $container;
        } elseif ($storageArea == Warehouse::AREA_STACK) {
            // 先找这个商品当前占据的密集区储位，把能够放下的储位都找出来
            $stackContainers = self::where('warehouse_id', $warehouseId)
                ->where('storage_area', Warehouse::AREA_STACK)
                ->where('commodity_id', $commodityId)
                ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                ->where('id', '!=', $fromContainer->id) //排除自身
                ->orderBy('maxcount', 'desc') // 按照容量排序
                ->get();
            // 只需要能放下库存的储位
            foreach ($stackContainers as $container) {
                if ($container->maxcount >= (int)$container->total_mounted_count + (int)$count) {
                    $recommendContainers[] = $container;
                }
            }
            Helper::writeLog('transfer', "get containers");
            Helper::writeLog('transfer', $recommendContainers);
            if (count($recommendContainers) == 0) { // 如果已有储位放不下，则推荐一个空储位
                $container = self::where('warehouse_id', $warehouseId)
                    ->where('storage_area', Warehouse::AREA_STACK)
                    ->whereIn('allow_type', [self::ALLOW_TYPE_ALL, self::ALLOW_TYPE_PUTAWAY]) // 不能转移到历史储位上
                    ->where('commodity_id', null)
                    ->orderBy('id', 'asc')
                    ->first();
                if (!$container) {
                    throw new LogicException(Helper::trans('warehouse-storage.get-commodity-transfer-container.no-space-for-count', ['count' => $count]));
                }
                $recommendContainers[] = $container;
            }
        }
        return $recommendContainers;
    }

    /**
     * @param $userId
     * 判断一个用户，是否能上架到一个密集区储位
     * 如果不能上到某个区域，那么抛出异常，并告知原因
     */
    public function canPutAwayToStackContainer($userId)
    {
        // 如果是流通区，那么不需要判断
        if ($this->storage_area == Warehouse::AREA_RACK) {
            return true;
        }

        $allUserConfig = config('stack_storage');
        if (!$allUserConfig['open']) { //是否启用了配置
            return true;
        }
        // 如果存在配置，则判断是否在配置范围内
        if (isset($allUserConfig[$userId]) && isset($allUserConfig[$userId][$this->warehouse_id])) {
            if (
                $this->container_id < $allUserConfig[$userId][$this->warehouse_id]['start']
                || $this->container_id > $allUserConfig[$userId][$this->warehouse_id]['end']
            ) {
                throw new LogicException(Helper::trans('warehouse-storage.can-put-away-to-stack-container.user-restricted', [
                    'userId' => $userId,
                    'start' => $allUserConfig[$userId][$this->warehouse_id]['start'],
                    'end' => $allUserConfig[$userId][$this->warehouse_id]['end']
                ]));
            }
        } else {
            // 该用户没有配置，但却准备上架任意一个配置了的区间
            foreach ($allUserConfig as $configedUserId => $config) {
                if (isset($config[$this->warehouse_id])) {
                    if (
                        $this->container_id >= $config[$this->warehouse_id]['start']
                        && $this->container_id <= $config[$this->warehouse_id]['end']
                    ) {
                        throw new LogicException(Helper::trans('warehouse-storage.can-put-away-to-stack-container.user-exclusive', [
                            'start' => $config[$this->warehouse_id]['start'],
                            'end' => $config[$this->warehouse_id]['end'],
                            'userId' => $configedUserId
                        ]));
                    }
                }
            }
        }
        return true;
    }

    /**
     * 如果一个用户配置了密集区独占储位，那么只能上架到密集区
     */
    public static function canOnlyPutAwayToStackContainer($userId, $warehouseId)
    {
        $allUserConfig = config('stack_storage');
        if ($allUserConfig['open'] && isset($allUserConfig[$userId]) && isset($allUserConfig[$userId][$warehouseId])) {
            return true;
        }

        return false;
    }

    /**
     * 获取拼接的储位编号
     * @return string
     */
    public function getJoinContainerIdAttribute()
    {
        return $this->letter_container_id ? $this->letter_container_id . '(' . $this->container_id . ')' : $this->container_id;
    }


    /**
     * @return array
     * 给定一批商品id 和 仓库id
     * 统计这些品在某仓库，不同类型的库存，包含：在库总数、头程上架数、小包转存数、退仓数、转运数 和 非转运数
     */
    public static function getCountGroupByType($commodityIds, $warehouseId)
    {
        $commodityTable = (new Commodity())->getTable();
        $commodityWarehousesTable = (new CommodityWarehouse())->getTable();
        $storageTable = (new WarehouseStorage())->getTable();
        $storageBoxesTable = (new WarehouseStorageBox())->getTable();
        $storageBoxCommodityTable = (new WarehouseStorageBoxCommodity())->getTable();

        $storagesByCommodity = self::query()
            ->join($storageBoxesTable, "{$storageBoxesTable}.container_id", '=', "{$storageTable}.id")
            ->join($storageBoxCommodityTable, "{$storageBoxCommodityTable}.box_id", '=', "{$storageBoxesTable}.id")
            ->join($commodityWarehousesTable, "{$storageBoxCommodityTable}.commodity_id", '=', "{$commodityWarehousesTable}.commodity_id")
            ->where("{$storageBoxesTable}.deleted_at", null)
            ->where("{$commodityWarehousesTable}.deleted_at", null)
            ->whereIn("{$storageBoxCommodityTable}.commodity_id", $commodityIds)
            ->where("{$storageTable}.warehouse_id", $warehouseId)
            ->where("{$storageBoxCommodityTable}.mounted_count", '>', 0)
            ->where("{$storageBoxCommodityTable}.deleted_at", null)
            ->where("{$commodityWarehousesTable}.warehouse_id", $warehouseId)
            ->get()
            ->groupBy('commodity_id');

        //锁定库存 = 所有下架方案的锁定数量 + 库内转移数量
        //同区域转移的数量不会生成下架方案，其它的全部有生成下架方案
        $lockCommodityBackLogs = WarehouseStorageCommodityBacklog::query()
            ->selectRaw("sum(count) as lock_count,commodity_id")
            ->where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $commodityIds)
            ->where('status', WarehouseStorageCommodityBacklog::STATUS_DRAFT)
            ->groupBy('commodity_id')
            ->get()
            ->groupBy('commodity_id');

        //同区域转移锁定数量
        $lockTasks = WarehouseStorageTask::query()
            ->selectRaw("sum(count) as lock_count,commodity_id")
            ->where('warehouse_id', $warehouseId)
            ->whereIn('commodity_id', $commodityIds)
            ->where('source_type', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER)
            ->where("status", WarehouseStorageTask::STATUS_DRAFT)
            ->groupBy('commodity_id')
            ->get()->groupBy('commodity_id');

        $result = [];
        foreach ($commodityIds as $commodityId) {
            $commodityStorages = $storagesByCommodity->get($commodityId);
            //下架方案总锁定数量
            $backLogLockCount = $lockCommodityBackLogs->get($commodityId) ? $lockCommodityBackLogs->get($commodityId)[0]->lock_count : 0; /** @phpstan-ignore-line */
            //同区域转移锁定数量
            $taskLockCount = $lockTasks->get($commodityId) ? $lockTasks->get($commodityId)[0]->lock_count : 0; /** @phpstan-ignore-line */
            //总锁定数量
            $lockCountTotal = $backLogLockCount + $taskLockCount;

            // 如果没有库存，各项直接返回0
            if (!$commodityStorages) {
                $result[$commodityId] = [
                    //小包头程
                    InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => 0,
                    'bulk_warehouse_entry' => 0,
                    'from_commodity' => 0,
                    'return_plan_entry' => 0,
                    'total' => 0,
                    'sorting_count' => 0,
                    'lock_total_count' => 0,
                    'transport' => 0,
                    'non_transport' => 0,
                    'non_transport_available' => 0,
                ];
                continue;
            }

            $total = $commodityStorages->sum('mounted_count');
            // 获得各个来源的数量，默认为0
            $inStockCountDetail = array_merge([
                InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => 0,
                'bulk_warehouse_entry' => 0,
                'from_commodity' => 0,
                'return_plan_entry' => 0,
                'total' => $total,
                'sorting_count' => $commodityStorages->first() ? $commodityStorages->first()->sorting_count : 0, /** @phpstan-ignore-line */
                'lock_total_count' => $lockCountTotal,//总锁定数量
            ], $commodityStorages->groupBy('source')->map(function ($item) {
                return $item->sum('mounted_count');
            })->toArray());
            // 转运库存 和 非转运库存
            $inStockCountDetail['transport'] = $commodityStorages->filter(function ($item) {
                return $item->is_transport;
            })->sum('mounted_count');
            $inStockCountDetail['non_transport'] = $commodityStorages->filter(function ($item) {
                return !$item->is_transport;
            })->sum('mounted_count');
            $inStockCountDetail['non_transport_available'] = $inStockCountDetail['non_transport'] - $inStockCountDetail['sorting_count'];
            //头程上架总数
            $inStockCountDetail['warehouse_entry_total'] = $inStockCountDetail['bulk_warehouse_entry'] + $inStockCountDetail[InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY];
            $result[$commodityId] = $inStockCountDetail;
        }
        return $result;
    }


    public static function getOrderedContainers($commodityId, $warehouseId, $isTransport = '-', $entryBoxIds = null, $pickBefore = null, $useOtherAttributeName = false, $ignoreMountedEmpty = false)
    {
        $storageTable = (new WarehouseStorage())->getTable();
        $storageBoxesTable = (new WarehouseStorageBox())->getTable();
        $storageBoxCommodityTable = (new WarehouseStorageBoxCommodity())->getTable();

        $items = collect([]);

        if ($isTransport === '-') {
            $boxType = [self::TYPE_TRANSPORT_BOX, self::TYPE_BOX];
            $truckType = [self::TYPE_TRANSPORT_TRUCK, self::TYPE_TRUCK];
        } else {
            $boxType = [$isTransport ? self::TYPE_TRANSPORT_BOX : self::TYPE_BOX];
            $truckType = [$isTransport ? self::TYPE_TRANSPORT_TRUCK : self::TYPE_TRUCK];
        }

        $sources = self::outboundOrderBySource();
        $selectSpecific1 = $useOtherAttributeName ? "{$storageTable}.container_id as storage_container_id" : "{$storageTable}.container_id";

        // 这里需要返回一个拼接 container_id 和 letter_container_id 的字段 join_container_id
        $query = WarehouseStorageBoxCommodity::query()
            ->join($storageBoxesTable, "{$storageBoxCommodityTable}.box_id", '=', "{$storageBoxesTable}.id")
            ->join($storageTable, "{$storageBoxesTable}.container_id", '=', "{$storageTable}.id")
            ->select(
                "{$storageBoxCommodityTable}.*",
                $selectSpecific1,
                DB::raw(<<<EOF
                    CASE
                        WHEN {$storageTable}.letter_container_id IS NOT NULL
                        THEN CONCAT({$storageTable}.letter_container_id, '(', {$storageTable}.container_id, ')')
                        ELSE {$storageTable}.container_id
                    END AS join_container_id
                EOF
                ),
                "{$storageTable}.source",
                "{$storageBoxesTable}.tracking_no as box_tracking_no"
            )
            ->where("{$storageTable}.warehouse_id", $warehouseId)
            ->where("{$storageBoxCommodityTable}.commodity_id", $commodityId);
//            ->orderBy('v2_warehouses_storages.numeric_container_id', 'asc');

        if ($ignoreMountedEmpty === false) {
            // 默认只从该产品还有库存的储位批次中，按先进先出原则取
            $query = $query->where('mounted_count', '>', 0)->orderBy("{$storageBoxCommodityTable}.put_on_at", 'asc');
        } else {
            // 强制忽略该产品是否有库存，取最后一次上架的批次
            $query = $query->orderBy("{$storageBoxCommodityTable}.put_on_at", 'desc');
        }


        // 提拣货物最后更新时间必须早于该订单最早可打印拣货单的时间
        if ($pickBefore) {
            $query = $query->where("{$storageBoxCommodityTable}.created_at", '<=', $pickBefore);
        }

        // 小转大，大宗头程，退仓扫描 按顺序提取
        foreach ($sources as $source) {
            $sourceQuery = clone $query;

            // 来自转运头程所占用的储位，要求根据指定的「头程箱子」找到指定的「储位箱子」
            // 头程箱子与储位箱子的映射关系在BulkStorageBoxMap中，
            if ($isTransport === true) {
                if (!$entryBoxIds) {
                    $entryBoxIds = [];
                }

                $sourceQuery = $sourceQuery->whereHas('box.boxMap', function ($q) use ($entryBoxIds) {
                    $q->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds);
                });
            }
            $sourceItems = $sourceQuery
                ->whereHas('box.container', function ($query) use ($source, $boxType) {
                    return $query
                        ->where('source', $source)
                        ->where(function (Builder $_query) use ($boxType) {
                            $_query->whereIn('type', $boxType)
                                ->orWhereNull('type');
                        });
                })
                ->get();
            if ($sourceItems->isNotEmpty()) {
                $items = $items->merge($sourceItems);
            }
        }

        // 卡车批次 提取
        $truckQuery = clone $query;

        // Deprecated: 2021-09-08 如果使用指定的储位箱子,存在可能扣减其他头程箱子对应的储位箱子的库存情况
        // Deprecated: 2021-09-08 所以取所有头程箱子的库存
        if ($isTransport === true) {
            if (!$entryBoxIds) {
                $entryBoxIds = [];
            }

            //$entryId = BulkWarehouseEntryBox::query()->whereIn('id', $entryBoxIds)->pluck('entry_id');
            //$entryBoxIds = BulkWarehouseEntryBox::query()->whereIn('entry_id', $entryId)->pluck('id');

            $truckQuery = $truckQuery->whereHas('box.boxMap', function ($q) use ($entryBoxIds) {
                $q->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds);
            });
        }

        $truckItems = $truckQuery
            ->whereHas('box.container', function (Builder $query) use ($truckType) {
                return $query->whereIn('type', $truckType)
                    ->orWhereNull('type');
            })
            ->get();
        if ($truckItems->isNotEmpty()) {
            $items = $items->merge($truckItems);
        }

        return $items;
    }
}
