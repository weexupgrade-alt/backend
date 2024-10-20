<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Temu\WarehouseStockApplyReceived;
use App\Models\Temu\TemuQueryEntries;
use App\Models\TemuSkuMap;
use App\Observers\UserDisableObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;
use App\Services\Inventory\Manager\WarehouseEntryManager;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HasStateTable;
use App\Traits\StateMachine;
use Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * @property int $item_count
 * @property int $item_real_count
 * @property int $item_mounted_count
 * @property string $created_at
 * @property User $user
 * @property Collection|null $items
 * @property \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntry|\App\WarehouseEntryBox[] $boxes
 */
class WarehouseEntry extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;
    use AssignWarehouse;
    use HasSnowflakePrimary;
    use HasStateTable;
    use CurrencyStorage;

    public const TYPE_SHIPPER_OFFICIAL = 'official';
    public const TYPE_SHIPPER_THIRDPARTY = 'thirdparty';

    public const STATE_DRAFT = 'draft';
    public const STATE_CONFIRMED = 'confirmed';
    public const STATE_SHIPPING = 'shipping';
    public const STATE_RESERVED = 'reserved';
    public const STATE_ON_SHELVES = 'on_shelves';
    public const SHOW_STATE_STOCKING = 'stocking'; // 清点中
    public const SHOW_STATE_DELETED = 'deleted'; // 已删除

    public const TYPE_EXPRESS = 'express'; // 快递
    public const TYPE_PARTLY = 'partly'; // 散卡
    public const TYPE_FULL = 'full'; // 整柜

    public const CHARGE_COUNTING = 'charge_counting';
    public const CHARGE_UNLOADING = 'charge_unloading';

    public const CHARGE_UNLOADING_OFFICIAL_FULL = 'unloading_official_full';
    public const CHARGE_UNLOADING_OFFICIAL_PARTLY = 'unloading_official_partly';
    public const CHARGE_UNLOADING_THIRDPARTY_FULL = 'unloading_thirdparty_full';
    public const CHARGE_UNLOADING_THIRDPARTY_PARTLY = 'unloading_thirdparty_partly';
    public const CHARGE_UNLOADING_THIRDPARTY_EXPRESS = 'unloading_thirdparty_express';

    protected $chargeManager = null;
    protected $chargeType = null;

    private $backendTaskMark = null;
    private $backendTaskMarkLoaded = null;

    protected $fillable = [
        'trackingNumber',
        'delivery',
        'selfDelivery',
        'remark',
        'sender',
        'address',
        'zipCode',
        'contact',
        'boxes_count',
        'warehouse_id',
        'user_id',
        'is_transport',
        'commercial_invoice_url',
        'packing_list_url',
        'customs_file_url',
        'entry_type', // 头程类型
        'is_official_shipper', // 是否至美通自营
        'has_live_unloading_charge', // 是否有当场卸柜费
        'container_standard', // 货柜规格
        'currency',
    ];

    protected $appends = [
        'total_items_count',
        'total_items_mounted_count',
        'total_items_real_count',
        'total_items_put_count', // 以上架商品数量
        'show_state'
    ];

    public $arrivedTruckCount; // 卡车实到卡板数量

    protected $table = 'v2_warehouse_entries';

    protected $casts = [
        'state_table' => 'array',
        'created_at' => 'datetime',
    ];

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'userId',
            ],
            [
                'type' => 'tag',
                'label' => 'entry_id',
                'name' => 'entryId',
            ],
            [
                'type' => 'tag',
                'label' => '运单号或柜号',
                'name' => 'trackingNumber',
            ],
            self::filterDate(),
            [
                'type' => 'select',
                'name' => 'state',
                'label' => '状态',
                'options' => 'enums.warehouse-entries-plan.state',
            ],
            [
                'type' => 'select',
                'name' => 'entryType',
                'label' => '发货类型',
                'options' => 'enums.warehouse-entries-plan.entryType',
            ],
            [
                'type' => 'select',
                'name' => 'isOfficialShipper',
                'label' => '是否由至美通承运',
                'options' => 'enums.bool',
            ],
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, // 草稿
            static::STATE_CONFIRMED, // 已确认
            static::STATE_SHIPPING, // 在途
            static::STATE_RESERVED, // 已预约
            static::STATE_ON_SHELVES, // 已上架
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMED,
                'before' => function () {
                    $this->beforeConfirm();
                },
                'after' => function () {
                },
            ],
            [
                'name' => 'confirm_shipping',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_SHIPPING,
                'after' => function () {
                },
            ],
            [
                'name' => 'approved',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_SHIPPING,
            ],
            [
                'name' => 'approve_failed',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_DRAFT,
            ],
            [
                'name' => 'reserved',
                'from' => static::STATE_SHIPPING,
                'to' => static::STATE_RESERVED,
                'after' => function () {
                },
            ],
            [
                'name' => 'cancel_reserved',
                'from' => static::STATE_RESERVED,
                'to' => static::STATE_SHIPPING,
            ],
            [
                'name' => 'finished',
                'from' => [
                    static::STATE_SHIPPING,
                    static::STATE_RESERVED,
                ],
                'to' => static::STATE_ON_SHELVES,
                'before' => function () {
                    $this->beforeFinished();
                },
                'after' => function () {
                    MessageHelper::createEntryReceivedMessages($this->user_id, $this->entryId, $this->warehouse_id);
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    // 关联清点表
    public function stockTake()
    {
        return $this->hasMany(WarehouseEntriesStocktake::class, 'source_id', 'id')
            ->whereIn('source', [
                //小包原有类型
                WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                //大宗原有类型
                WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
                WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            ]);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function boxes()
    {
        return $this->hasMany(WarehouseEntryBox::class, 'entry_id');
    }

    /**
     * @return HasManyThrough
     */
    public function items()
    {
        return $this->hasManyThrough(WarehouseEntryBoxItem::class, WarehouseEntryBox::class, 'entry_id', 'box_id');
    }

    public function orders()
    {
        return $this->hasMany(OutboundOrder::class, 'entry_id');
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function reservation()
    {
        return $this->morphOne(Reservation::class, 'reservable');
    }

    public function temuEntry()
    {
        return $this->morphOne(TemuQueryEntries::class, 'entryable');
    }

    public function scopeShipping($query)
    {
        return $query->whereIn('state', static::userShippingState());
    }

    public function getBoxInstances()
    {
        return new WarehouseEntryBox();
    }

    public function getBoxItemInstances()
    {
        return new WarehouseEntryBoxItem();
    }

    public function getTotalItemsCountAttribute()
    {
        return $this->item_count;
    }

    public function getTotalItemsRealCountAttribute()
    {
        return $this->item_real_count;
    }

    public function getTotalItemsMountedCountAttribute()
    {
        return $this->item_mounted_count;
    }

    /**
     * 已上架商品数量
     */
    public function getTotalItemsPutCountAttribute()
    {
        return $this->getTotalItemsRealCountAttribute();
    }

    /**
     * 获取首次上架时间
     */
    public function getFirstPutOnTime($id)
    {
        $info = WarehousesStorageCommodity::query()->where("source", "warehouse-entry")
            ->where("source_id", $id)
            ->orderBy("put_on_at", "asc")
            ->first();
        if ($info) {
            return $info->put_on_at;
        } else {
            return null;
        }
    }

    /**
     * @param $entries
     * 批量获取首次上架时间
     */
    public static function getFirstPutOnTimeBatch($entries)
    {
        $entries_ids = $entries->pluck('id')->toArray();

        $batch = WarehousesStorageCommodity::whereIn('source_id', $entries_ids)->where('source', 'warehouse-entry')
            ->orderBy('put_on_at')->get()->groupBy('source_id')->toArray();
        foreach ($entries as $entry) {
            if (isset($batch[$entry->id])) {
                $entry->put_on_at = $batch[$entry->id][0]['put_on_at'];
            }
        }
        return $entries;
    }

    protected function getBackendTaskMark($reload = false)
    {
        if (!isset($this->backendTaskMarkLoaded) || $reload) {
            $this->backendTaskMark = BackendTaskService::getJobMark(static::class, $this->id);
            $this->backendTaskMarkLoaded = true;
            if (empty($this->backendTaskMark)) {
                $this->backendTaskMark = [
                    'action' => null,
                ];
            }
        }
        return $this->backendTaskMark;
    }

    public function getShowStateAttribute()
    {
        $showState = $this->state;
        $backendTaskMark = $this->getBackendTaskMark();
        if (!empty($backendTaskMark['action'])) {
            switch ($backendTaskMark['action']) {
                case 'confirm':
                    $showState = 'confirming';
                    break;
                case 'delete':
                    $showState = 'deleting';
                    break;
            }
        }
        // 已删除
        if (!empty($this->deleted_at)) {
            return self::SHOW_STATE_DELETED;
        }
        // 清点中的状态
        // 查看是否是清点中状态, 只判断已确定,在途，已预约的订单，
        // 如果订单已完成，理论上存在废弃的清点单，所以这里订单状态限制为如果是已确认的订单，那么再去查看是否符合清点中的状态
        if (in_array($this->state, self::ofStockTakeState())) {
            // 关联的清点单中是否有正在处理的清点单
            $count = collect($this->stockTake)->filter(function ($row) {
                return in_array($row->status, WarehouseEntriesStocktake::getStockingStatus());
            })->count();
            // 如果有订单状态设置为清点中
            if ($count > 0) {
                return self::SHOW_STATE_STOCKING;
            }
        }

        return $showState;
    }

    /**
     * 以下状态可能存在清点中的状态，对于前端显示来说优先显示清点中的状态
     * @return string[]
     */
    public static function ofStockTakeState()
    {
        return [
            WarehouseEntry::STATE_CONFIRMED,
            WarehouseEntry::STATE_SHIPPING,
            WarehouseEntry::STATE_RESERVED,
        ];
    }

    // 用户看到的「运输中」状态
    public static function userShippingState()
    {
        return [
            static::STATE_CONFIRMED,
            static::STATE_SHIPPING,
            static::STATE_RESERVED
        ];
    }

    public static function adminCanDeleteStates()
    {
        $r = [
            static::STATE_DRAFT,
            static::STATE_CONFIRMED,
            static::STATE_SHIPPING,
            static::STATE_RESERVED
        ];
        return $r;
    }

    public static function calcEntryId($user_id)
    {
        $today = date('ymd');
        $key = $user_id . $today . 'warehouseentry';

        $entryId = 1;

        if (Cache::has($key)) {
            $oldEntryId = Cache::get($key);
            $entryId = intval($oldEntryId) + 1;
        }

        $entryId = str_pad($entryId, 4, '0', STR_PAD_LEFT);

        $expiresAt = Carbon::now()->addDays(2);

        Cache::put($key, $entryId, $expiresAt);

        return static::orderIdPrefix() . $user_id . $today . $entryId;
    }

    protected static function orderIdPrefix()
    {
        return 'A';
    }

    protected static function commodityQuery()
    {
        return Commodity::query();
    }

    public static function initState()
    {
        return static::STATE_DRAFT;
    }

    public static function supportEntryType($isOfficial, $entryType)
    {
        $types = [
            static::TYPE_PARTLY,
            static::TYPE_FULL,
        ];

        if (!$isOfficial) {
            $types[] = static::TYPE_EXPRESS;
        }

        return in_array($entryType, $types);
    }

    public function allMounted()
    {
        return $this->items->reduce(function ($carry, $item) {
            $mounted = $item->mounted();

            return $carry && $mounted;
        }, true);
    }

    // 是否可以上架
    public function canPutAway()
    {
        // 已上架状态，可以多次上架
        if ($this->state == static::STATE_ON_SHELVES) {
            return true;
        }

        if (!$this->canRunEvent('finished')) {
            return false;
        }

        if ($this->state == static::STATE_SHIPPING && in_array($this->entry_type, [static::TYPE_EXPRESS, static::TYPE_PARTLY])) {
            // 快递和散卡允许「在途」状态上架
            return true;
        } elseif ($this->state == static::STATE_RESERVED && in_array($this->entry_type, [static::TYPE_FULL, static::TYPE_PARTLY])) {
            // 整柜和散卡允许在「已预约」状态上架
            return true;
        }

        return false;
    }

    public function beforeFinished()
    {
        if (!$this->canPutAway()) {
            throw new LogicException("Cant finish entry.");
        }
    }

    public function beforeConfirm()
    {
        $this->validateOrderItems();
    }

    public function validateOrderItems()
    {
        $commodityIds = collect($this->items)->pluck('commodity_id')->all();

        $exists = collect($commodityIds)->every(function ($value, $key) {
            return static::commodityQuery()->find($value);
        });
        if (!$exists) {
            throw new LogicException('订单存在未知的产品，请检查并修改');
        }
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table ?? [], [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    // IChargeable implements
    public function runCharge($params)
    {
        $res = [];
        $now = Carbon::now();
        list($shelvesData, $stockTakeId, $isTransport) = $params;

        DB::transaction(function () use (&$res, $shelvesData, $stockTakeId, $now, $isTransport) {
            // 保存货柜规格，执行扣费
            // 入库单可重复上架，只有第一次上架需要执行扣费
            if ($this->canRunEvent('finished')) {
                $this->setChargeType(static::CHARGE_UNLOADING);
//                $this->container_standard = $containerStandard;
//                if ($this->entry_type == static::TYPE_FULL) {
//                    $this->has_live_unloading_charge = $hasLiveUnloadingCharge;
//                }
                $this->save();

                $manager = $this->getChargeManager();
                $manager->setMeta(['warehouse_id' => $this->warehouse_id]);
                $manager->doCharge();
            }

            // 获取清点详情
            $stockTake = WarehouseEntriesStocktake::query()->findOrFail($stockTakeId);

            // 走到这一步接下来就是要上架了，将本次上架数量 回写到 $entry 的 item_real_count 属性内
            // 如果是转运，那么则从箱子内拿取上架的商品数量
            if ($isTransport) {
                $stockTakeBoxes = $stockTake->boxes;
                $boxItems = WarehouseEntryBoxItem::query()->select(['id', 'count', 'commodity_id', 'box_id'])
                    ->whereIn('box_id', $stockTakeBoxes->pluck('box_id')->toArray())
                    ->get();
                $this->item_real_count += $boxItems->sum('count');
                $this->item_mounted_count += $boxItems->sum('count');
                $this->save();
            } else {
                $item_real_count = collect($shelvesData)->pluck('count')->sum();
                $this->item_real_count += $item_real_count;
                $this->item_mounted_count += $item_real_count;
                $this->save();
            }

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new WarehousesPutStorageBatch();
            $storageBatch->user_id = $this->user_id;
            $storageBatch->warehouse_id = $this->warehouse_id;
            $storageBatch->source = InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY;
            $storageBatch->source_id = $this->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            // 执行上架，增加库存
            foreach ($shelvesData as $data) {
                // 如果是转运，则是以整箱来上架的，不走产品的transferCount参数,
                // 将需要上架的箱子通过externalData 传递
                $commodity = new Commodity();
                $commodity->transferCount = 0;
                // 如果是非转运，则以产品为主
                if (!$isTransport) {
                    $commodity = Commodity::query()->find($data['commodity_id']);
                    if (empty($commodity)) {
                        throw new LogicException($data['commodity_id'] . '，商品不存在');
                    }
                    $commodity->transferCount = $data['count'];
                }
                // 库存变更
                /** @var WarehouseEntryManager $manager */
                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
                $manager->setExternalData(
                    array_merge(
                        $data,
                        [
                            'stockTake' => $stockTake,
                            'warehouse_id' => $this->warehouse_id,
                            'warehouse_entry_id' => $this->id,
                            'stocktake_id' => $stockTakeId,
                            'entry' => $this,
                            'stocktake_item_id' => $data['stocktake_item_id'] ?? null,
                            'storageBatch' => $storageBatch,
                            'now' => $now,
                            // is_full 的判断比较特殊，传递的是 true or false
                            // 这里如果传递进来的有这个字段，那么直接拿取数据来使用
                            'is_full' => in_array('is_full', array_keys($data)) ? $data['is_full'] : null,
                            'is_transport' => $isTransport,
                            'is_truck' => $this->is_truck ?? null,
                        ]
                    )
                );
                $manager->setMeta('头程号：' . $this->entryId);
                $manager->setStorageArea($data['storage_area']); // 设置区域
                $manager->setMaxcount($data['maxcount'] ?? null);  // 最大发货数量
                $manager->setContainerId($data['container_id']);  // 储位编号
                $manager->doInventory();

                $res[$commodity->id] = $manager->result;
            }

            $this->saveStateTable();
            // 入库单可重复上架，只有第一次上架需要执行finished
            if ($this->canRunEvent('finished')) {
                $this->runEvent('finished');
            }
        });
        // 暂时注释未对接的temu推送
//        if (TemuSkuMap::where('user_id', $this->user_id)->exists()) {
//            // 上架数量变更推送 事务提交后在触发，可能会多次触发 因为可以多次清点 多次上架
//            WarehouseStockApplyReceived::dispatch($this->toArray())->onQueue('temu:warehouse-stock-apply-received');
//        }

        return $res;
    }

    public function setChargeType($type)
    {
        if (!in_array($type, [static::CHARGE_COUNTING, static::CHARGE_UNLOADING])) {
            throw new LogicException('不支持扣费的头程类型');
        }

        if ($type == static::CHARGE_UNLOADING) {
            $official = $this->is_official_shipper ? static::TYPE_SHIPPER_OFFICIAL : static::TYPE_SHIPPER_THIRDPARTY;
            $entryType = $this->entry_type;

            if (!static::supportEntryType($this->is_official_shipper, $this->entry_type)) {
                throw new LogicException('不支持扣费的头程类型1');
            }

            $type = "unloading_{$official}_{$entryType}";
        }

        $this->chargeType = $type;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $type = $this->chargeType;
            $this->chargeManager = $this->chargeItemsMap()[$type];
        }

        return $this->chargeManager;
    }

    protected function chargeItemsMap()
    {
        return [
            //static::CHARGE_COUNTING => new Services\Charge\Manager\BulkWarehouseEntry\CountingManager($this),
            static::CHARGE_UNLOADING_OFFICIAL_FULL => new Services\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_OFFICIAL_PARTLY => new Services\Charge\Manager\WarehouseEntry\Official\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_FULL => new Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_PARTLY => new Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_EXPRESS => new Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingExpressManager($this),
        ];
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.warehouse-entries.full-access',
            $currentWarehouse
        );
    }

    public function performWarehouseHandleItems()
    {
        $entryId = $this->entryId;

        if (0 === strpos($entryId, 'A')) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $this->user_id,
                User::class,
                $this->warehouse_id,
                'warehouse-entries'
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $this->warehouse_id,
                    'warehouse-entries'
                );
            }
        }
        if (0 === strpos($entryId, 'BA')) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $this->user_id,
                User::class,
                $this->warehouse_id,
                'bulk-warehouse-entries'
            );
            foreach ($this->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $this->warehouse_id,
                    'bulk-warehouse-entries'
                );
            }
        }
    }


    // 将头程中的货物，根据实到的箱数arrivedTruckCount，平均分配
    public function averageItemsToBoxes($boxItems, $arrivedTruckCount, $isTransport)
    {
        $tempResult = $this->mapBoxesByPrimaryId($boxItems, true);
        $warehouseBoxes = [];

        //如果是转运，则储位箱数要与头程一致，不在拆分
        if ($isTransport) {
            foreach ($tempResult['boxMap'] as $box) {
                $warehouseBoxes[] = $this->buildBulkWarehouseBox($box, true, $isTransport);
            }

            return $warehouseBoxes;
        }


        $itemCollect = $tempResult['boxMap'];
        $planTotalItemsCount = $tempResult['totalCount'];

        // 货物按照卡板平均分配
        if ($planTotalItemsCount < $arrivedTruckCount) {
            // 卡车批次货物总数不能比卡板数小，否则不够分
            throw new LogicException("Items total count must greater than arrived count.");
        }

        $arrivedItemsCountPerBox = ceil($planTotalItemsCount / $arrivedTruckCount);
        $tempBoxItemMap = [];
        $boxLoopKey = 0;

        foreach ($itemCollect as $boxPrimaryId => $box) {
            foreach ($box['items'] as $commodityId => $commodityCount) {
                $itemsLeftCount = $commodityCount;

                while ($itemsLeftCount > 0) {
                    if (!isset($tempBoxItemMap[$boxLoopKey])) {
                        $tempBoxItemMap[$boxLoopKey]['items'] = [$commodityId => 0];
                        $tempBoxItemMap[$boxLoopKey]['entryBoxIds'] = [];
                    }
                    if (!isset($tempBoxItemMap[$boxLoopKey]['items'][$commodityId])) {
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] = 0;
                    }
                    // 构造出来被装填的箱子剩余可用空间
                    $boxSpaceLeft = $arrivedItemsCountPerBox - collect($tempBoxItemMap[$boxLoopKey]['items'])->sum();

                    if (!in_array($boxPrimaryId, $tempBoxItemMap[$boxLoopKey]['entryBoxIds'])) {
                        $tempBoxItemMap[$boxLoopKey]['entryBoxIds'][] = $boxPrimaryId;
                    }

                    if ($itemsLeftCount >= $boxSpaceLeft) {
                        // 还未分配的可用货物数 大于等于 箱子剩余可用空间，则将该箱子装满，箱子ID自增
                        $itemsLeftCount -= $boxSpaceLeft;
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] += $boxSpaceLeft;
                        ++$boxLoopKey;
                    } else {
                        // 还未分配的可用货物数 小于 箱子剩余可用空间，则将剩余货物全部放入该箱
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] += $itemsLeftCount;
                        $itemsLeftCount = 0;
                    }
                }
            }
        }

        Helper::writeLog('debug', json_encode($tempBoxItemMap));

        foreach ($tempBoxItemMap as $boxItems) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($boxItems, true, $isTransport);
        }
        return $warehouseBoxes;
    }

    // 将转运的头程中的分箱转化为放置进储位的分箱
    public function transportItemsToBoxes($boxItems, $isTransport)
    {
        $tempBoxes = $this->mapBoxesByPrimaryId($boxItems);
        $warehouseBoxes = [];

        foreach ($tempBoxes as $box) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($box, false, $isTransport);
        }

        return $warehouseBoxes;
    }

    // 大宗头程入库前分箱
    public function transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport)
    {
        // 卡车批次，无论是否转运，都按照头程的货物总数平均分配到批次内，一个批次 = 一个箱子 = 一个储位
        if ($isTruck) {
            return $this->averageItemsToBoxes($boxItems, $arrivedTruckCount, $isTransport);
        }

        // 普通头程，无论是否转运，都以头程中的箱子为储位中的箱子
        return $this->transportItemsToBoxes($boxItems, $isTransport);
    }

    // 使用产品和数量构造储位箱子对象
    private function buildBulkWarehouseBox($box, $isTruck, $isTransport): BulkWarehouseBox
    {
        $barcodes = [];
        foreach ($box['items'] as $commodityId => $count) {
            $barcodes[] = [
                'barcode' => Commodity::find($commodityId)->barCode,
                'count' => $count
            ];
        }

        if (!$barcodes) {
            throw new LogicException(__("exceptions.barcode-required"));
        }

        $buildBox = BulkWarehouseBox::putAwayBuild(
            $barcodes,
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck,
            $isTransport
        );

        $buildBox->setMeta('entryId', $this->entryId);
        // TODO 保存储位下箱子货物原本来自哪个头程的哪个箱子
        $buildBox->setMeta('entryBoxIds', $box['entryBoxIds']);

        if (!$isTruck) {
            // TODO 上架后弹出label和打印拣货单时使用
            // 非BulkWarehouseEntryBox主键，客户自定义的箱子唯一标识名
            $buildBox->setMeta('boxId', $box['boxId']);
            $buildBox->setMeta('box', BulkWarehouseEntryBox::find($box['entryBoxIds'][0]));
            $buildBox->setMeta('key', $this->boxes->search(function ($item, $key) use ($box) {
                return $item->boxId == $box['boxId'];
            }));
        }

        return $buildBox;
    }

    /**
     * 构建非转运箱子： 1个储位 = 1个箱子 = 1个产品
     */
    public function buildNonTransportBox($boxitem, $isTruck)
    {
        $buildBox = BulkWarehouseBox::putAwayBuild(
            [
                [
                    'barcode' => Commodity::find($boxitem['commodity_id'])->barCode,
                    'count' => $boxitem['count']
                ]
            ],
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck,
            false
        );

        $buildBox->setMeta('entryId', $this->entryId);
        return $buildBox;
    }

    private function mapBoxesByPrimaryId($boxItems, $withTotalCount = false)
    {
        $totalCount = 0;
        $boxMap = [];

        $boxIds = [];
        $itemMap = [];
        foreach ($boxItems as $boxItem) {
            $boxIds[] = $boxItem['id'];
            $itemMap[$boxItem['id']] = $boxItem;
        }

        WarehouseEntryBoxItem::whereIn('id', $boxIds)->chunk(500, function ($items) use ($itemMap, &$boxMap, &$totalCount) {
            foreach ($items as $item) {
                $boxItem = $itemMap[$item->id];
                if (!$item || $item->box_id != $boxItem['box_id'] || $item->commodity_id != $boxItem['commodity_id']) {
                    throw new LogicException("Box item validate error.");
                }

                //WarehouseEntryBox 只能上架一次
                if ($item->box && $item->box->state == WarehouseEntryBox::STATE_CHECKED) {
                    throw new LogicException("Box state validate error.");
                }

                if (!isset($boxMap[$boxItem['box_id']])) {
                    $boxMap[$boxItem['box_id']] = [];
                }

                if (!isset($boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']])) {
                    $boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']] = 0;
                }

                $boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']] += $boxItem['count'];
                $boxMap[$boxItem['box_id']]['boxId'] = $item->box->boxId;
                $boxMap[$boxItem['box_id']]['entryBoxIds'] = [$boxItem['box_id']];

                $totalCount += $boxItem['count'];
            }
        });

        if ($withTotalCount) {
            return [
                'boxMap' => $boxMap,
                'totalCount' => $totalCount,
            ];
        }

        return $boxMap;
    }

    // 居中左间距
    public function writeText($image, $fontColor, $fontSize, $bgWidth, $y, $text)
    {
        $textWidth = 53 * mb_strlen($text);
        $x = ceil(($bgWidth - $textWidth) / 2);

        imagettftext($image, $fontSize, 0, $x, $y, $fontColor, storage_path('/fonts/SourceSansPro-Regular.ttf'), $text);
    }

    public function sortImageUrl($key, $box, $containerId)
    {
        $width = 1800;
        $height = 1200;
        $fontSize = 80;

        $image = imagecreate($width, $height);
        imagecolorallocate($image, 255, 255, 255);
        $textColor = imagecolorallocate($image, 0, 0, 0);

        // todo: 修改为 1储位1箱子1产品之后，需要确定打印内容如何变化
        // $this->writeText($image, $textColor, $fontSize, $width, 300, $this->entryId . '.' . $box->boxId);
        $this->writeText($image, $textColor, $fontSize, $width, 600, ($key + 1) . '/' . count($this->boxes));
        $this->writeText($image, $textColor, $fontSize, $width, 900, $containerId);

        $fileKey = 'sort-image-of-' . time();

        $filePath = public_path($fileKey . '.png');

        imagepng($image, $filePath);
        imagedestroy($image);

        $year = date('Y');
        $month = date('m');
        $fileKey = "sort-images/{$year}/{$month}/sort-image-of-" . rand(1000, 9999) . '-' . $this->entryId;
        Helper::uploadOss($filePath, $fileKey);
        $originUrl = Helper::ossUrl($fileKey);

        //清理临时文件
        Helper::writeLog('rm_sort_image', $filePath);
        @unlink($filePath);

        return $originUrl;
    }


    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::currencyBoot();
        // 业务删除时，标明业务结束
        self::observe(CommodityMergeBuCreatedObserver::class);

        self::creating(function ($model) {
            $model->entryId = self::calcEntryId($model->user_id);
            $model->state = self::initState();
        });

        self::created(function ($model) {
            $entryId = $model->entryId;
            if (0 === strpos($entryId, 'RP')) {
                //退仓计划不处理
            } else {
                // 创建完头程之后给管理员发消息
                MessageHelper::notifyEntryCreated($model);
            }
            $model->performWarehouseHandleItems();
        });

        self::updated(function ($model) {
            $model->performWarehouseHandleItems();
        });

        //只有调用类为当前类则注册DataTypeObserver。防止子类继承也直接注册上
        //注意ReturnPlanEntry也继承此类。而ReturnPlanEntry是不需要注册DataTypeObserver的
        if (in_array(get_called_class(), [WarehouseEntry::class, BulkWarehouseEntry::class])) {
            self::observe(CreateDataTypeObserver::class);
        }
        self::observe(UserDisableObserver::class);
    }

    protected static function booted()
    {
    }
}
