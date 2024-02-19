<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Inventory\Logger\BulkCommodityDiscardLogBuilder;
use App\Services\Inventory\Logger\BulkReturnErrorMatchedLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\RobotTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class BulkCommodity extends Commodity implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    private $chargeManager = null;
    private $inventoryManager = null;
    public $transferCount = 0;
    public $currency;

    protected $table = 'bulk_commodities';

    protected $fillable = [
        'SKU',
        'barCode',
        'declareEnglishName',
        'declareChineseName',
        'description',
        'declareValue',
        'weight',
        'width',
        'length',
        'height',
        'platformSKU',
        'hsCode',
        'provenance',
        'hasBattery',
        'state',
        'image',
        'url',
        'category_id',
        'user_id',
        'lower_than',
        'warehouse_id',
    ];

    public static $rules = [
        'barCode' => 'required|letters|unique:bulk_commodities',
        'SKU' => 'required|letters|max:35',
        'declareEnglishName' => 'required',
        'declareChineseName' => 'required',
        'declareValue' => 'required|numeric',
        'weight' => 'required|numeric|gt:0',
        'length' => 'required|numeric|gt:0',
        'height' => 'required|numeric|gt:0',
        'width' => 'required|numeric|gt:0',
        'category_id' => 'required',
    ];

    protected static $miniPool = [];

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
                'label' => 'filter.SKU',
                'name' => 'barCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'name',
                'name' => 'name',
            ],
            [
                'type' => 'select',
                'label' => 'category',
                'name' => 'categoryId',
                'options' => 'models.commodities.enums.categories',
            ],
            [
                'type' => 'select',
                'name' => 'isEnabled',
                'label' => 'isEnabled',
                'options' => 'enums.commodity-enable'
            ],
        ];
    }

    public function warehouses()
    {
        return $this->hasMany(BulkCommodityWarehouse::class, 'commodity_id');
    }

    /**
     * @param $warehouseId
     * @param $lockForUpdate
     * @return CommodityWarehouse|\Illuminate\Database\Eloquent\Model|\Illuminate\Database\Eloquent\Relations\HasMany|\LaravelIdea\Helper\App\_IH_CommodityWarehouse_QB|object
     * @throws InventoryException
     */
    public function commodityWarehouse($warehouseId, $lockForUpdate = false)
    {
        $query = $this->warehouses()
            ->where('warehouse_id', $warehouseId);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $warehouse = $query->first();

        if (!$warehouse) {
            throw new InventoryException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }
        return $warehouse;
    }

    public function logs()
    {
        return $this->morphMany(ModelLog::class, 'logable');
    }

    public function warehouseLogs()
    {
        return $this->morphMany(BulkWarehouseInventoryLog::class, 'logable');
    }

    public function returnBoxItem()
    {
        return $this->hasMany(ReturnPlanEntryBoxItem::class, 'commodity_id');
    }

    public function storageItems()
    {
        return $this->hasMany(BulkStorageBoxItem::class, 'commodity_id');
    }

    public function fillWarehouse()
    {
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $this->warehouses()->create([
                'warehouse_id' => $warehouse->id,
                'total_mounted_count' => 0,
            ]);
        }
    }

    public function scopeWithoutDisabled($query)
    {
        return $query->where('state', 'enabled');
    }

    public function getBarCodeAttribute()
    {
        return trim($this->attributes['barCode'] ?? '');
    }

    public function setBarCodeAttribute($value)
    {
        $this->attributes['barCode'] = trim($value);
    }

    public function barCodeFromUser()
    {
        return true;
    }

    public function fixWidthLengthHeightWeight($length, $height, $width, $weight)
    {
        if ($this->return_scan != 0) {
            return;
        }

        $this->length = $length;
        $this->height = $height;
        $this->width = $width;
        $this->weight = $weight;
        $this->return_scan = 1;
        $this->save();
    }

    // 增加库存
    public function addWarehouseMountedCount($count, $warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId, true);

        $beforeCount = $warehouse->total_mounted_count ?? 0;
        $newCount = $beforeCount + $count;

        $warehouse->total_mounted_count = $newCount;
        if (!$warehouse->save()) {
            throw new InventoryException('Warehouse TotalMountedCount 保存失败');
        }

        return [$beforeCount, $newCount];
    }

    // 减少库存
    public function deduceWarehouseMountedCount($count, $warehouseId)
    {
        $count = $count > 0 ? $count : 0;
        $warehouse = $this->commodityWarehouse($warehouseId, true);

        $beforeCount = $warehouse->total_mounted_count ?? 0;
        $newCount = $beforeCount - $count;

        $warehouse->total_mounted_count = $newCount;
        if (!$warehouse->save()) {
            throw new InventoryException('Warehouse TotalMountedCount 保存失败');
        }

        return [$beforeCount, $newCount];
    }

    /**
     * 从bulk_commodity_warehouses表取出来的库存总数
     * 注意：如果要做增删改使用，应该用warehouseMountedCountRealTime()
     */
    public function warehouseMountedCount($warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId);
        return $warehouse->total_mounted_count ?? 0;
    }

    /**
     * @param $warehouseId
     * @return \Illuminate\Database\Eloquent\HigherOrderBuilderProxy|int|mixed
     * alias for warehouseMountedCount
     */
    public function totalCountByWarehouse($warehouseId, $area = null)
    {
        return $this->warehouseMountedCount($warehouseId);
    }


    /**
     * 非转运储位可用数量：
     * 非转运储位数量 - 分拣中数量
     */
    public function availableCount($warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId);
        return $this->warehouseNotTransportMountedCountRealTime($warehouseId) - $warehouse->sorting_count;
    }

    public function sortingCountByWarehouse($warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId);
        return $warehouse->sorting_count ?? 0;
    }

    /**
     * 从占据储位的boxItem实时累加出来的库存总数
     */
    public function warehouseMountedCountRealTime($warehouseId)
    {
        return BulkStorageBoxItem::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->whereHas('box.container', function ($query) use ($warehouseId) {
                return $query->where('warehouse_id', $warehouseId);
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->sum('mounted_count');
    }

    /**
     * @param $warehouseId
     * @return int
     * 通过 $isTransport 参数，统计转运 或 非转运的库存
     */
    public function warehouseMountedCountRealTimeByType($warehouseId, $isTransport = false)
    {
        if ($isTransport) {
            $container_type = [BulkWarehouseStorage::TYPE_TRANSPORT_BOX, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK];
        } else {
            $container_type = [BulkWarehouseStorage::TYPE_BOX, BulkWarehouseStorage::TYPE_TRUCK];
        }
        return BulkStorageBoxItem::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->whereHas('box.container', function ($query) use ($container_type, $warehouseId) {
                return $query->where('warehouse_id', $warehouseId)
                    ->whereIn('type', $container_type);
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->sum('mounted_count');
    }

    /**
     * 统计非转运储位的实时库存
     * @param $warehouseId
     * @return int
     */
    public function warehouseNotTransportMountedCountRealTime($warehouseId)
    {
        return $this->warehouseMountedCountRealTimeByType($warehouseId, false);
    }

    /**
     * 统计转运储位的实时库存
     * @param $warehouseId
     * @return int
     */
    public function warehouseTransportMountedCountRealTime($warehouseId)
    {
        return $this->warehouseMountedCountRealTimeByType($warehouseId, true);
    }

    // 占用的储位ID
    public function warehouseStorageId($warehouseId)
    {
        $item = BulkStorageBoxItem::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->whereHas('box.container', function ($query) use ($warehouseId) {
                return $query->where('warehouse_id', $warehouseId);
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->first();

        $box = BulkStorageBox::find($item->box_id);
        return $box->container_id;
    }

    // 大转小
    public function toCommodity($changeCount, $warehouseId, $commonCommodity, $shelvesData)
    {
        \DB::transaction(function () use ($changeCount, $warehouseId, $commonCommodity, $shelvesData) {
            $this->transferCount = $changeCount;

            // 转移库存，扣减大宗库存，增加一般库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY
            );
            $inventoryManager->setCommodity($commonCommodity);
            $inventoryManager->setExternalData([
                'warehouse_id' => $warehouseId,
                'shelvesData' => $shelvesData,
                // warehouse total_mounted_count 大于 change_count，则忽略mounted_count的值
                // 'ignore_mounted_count' => ($changeCount <= $this->warehouseMountedCountRealTime($warehouseId))
            ]);
            $inventoryManager->doInventory();

            // 保存价目明细
            $this->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $warehouseId,]);
            $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);
        });
    }

    public function fetchReturnPlanEntryError()
    {
        \DB::transaction(function () {
            $entryErrors = ReturnPlanEntryError::query()
                ->where('barcode', $this->barCode)
                ->whereNull('new_barcode')
                ->get();

            if (!$entryErrors) {
                return;
            }

            foreach ($entryErrors as $entryError) {
                // 异常货物同tracking所占储位对应的产品，该异常货物上架后就放该储位该tracking下
                $warehouseId = $entryError->storageBox->container->warehouse_id;
                $errorCommodity = static::query()->where('barCode', $this->barCode)->first();

                if (!$errorCommodity) {
                    continue;
                }

                $warehouseBox = BulkWarehouseBox::build(
                    [
                        [
                            'commodity' => $errorCommodity,
                            'count' => $entryError->count,
                        ],
                    ],
                    $warehouseId,
                    BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
                    $entryError->tracking
                );

                //创建上架批次记录 (一次异常就是一次上架批次); 并在后续确定需要创建boxItem的时候才save。
                $storageBatch = new BulkWarehousesPutStorageBatch();
                $storageBatch->user_id = $warehouseBox->userId();
                $storageBatch->warehouse_id = $warehouseBox->warehouseId();
                $storageBatch->source = $warehouseBox->sourceFrom();
                $storageBatch->source_id = $entryError->entryBox ? $entryError->entryBox->entry_id : null;
                $storageBatch->put_at = Carbon::now();

                // 占用储位，储位下的tracking
                $warehouseBox->setMeta('storageBatch', $storageBatch);
                $container = BulkWarehouseStorage::putAway($warehouseBox);

                // 货物库存增加
                list($_beforeCount, $_afterCount) = $this->addWarehouseMountedCount($entryError->count, $warehouseId);

                // 异常货物转为正常货物, 该barcode不再属于异常货物
                $entryError->delete();

                $meta = ['action' => 'error-commodity-barcode-matched'];

                $logger = new BulkWarehouseInventoryLogger();
                $logger->setBulkCommodity($this);
                $logger->setMeta($meta);
                $logger->setWarehouseId($warehouseId);
                $logger->setContainerId($container->id);
                $logger->setContainers($container->container_id);
                $logger->setAddQuantity($entryError->count);
                $logger->setBeforeQuantity($_beforeCount);
                $logger->setMeta($meta);

                $logBuilder = new BulkReturnErrorMatchedLogBuilder();
                $logBuilder->setChangedLog($logger);
                $logBuilder->saveLog();
            }
        });
    }

    public function getInventoryManager($type)
    {
        if (!$this->inventoryManager) {
            $this->inventoryManager = $this->inventoryTypesMap()[$type];
        }
        return $this->inventoryManager;
    }

    protected function inventoryTypesMap()
    {
        return [
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY => new Services\Inventory\Manager\BulkCommodityManager($this),
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => new Services\Inventory\Manager\ReturnPlanErrorManager($this),
        ];
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\BulkCommodityManager($this);
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }

    public function toArray()
    {
        $data = parent::toArray();
        $data['barCode'] = $this->barCode;
        return $data;
    }

    // 弃置货物
    public static function discard($commodityId, $warehouseId, $needCount, $discardOrderId)
    {
        $commodity = BulkCommodity::find($commodityId);
        if (!$commodity) {
            throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $commodityId]));
        }

        // 扣减前总库存，出入库日志使用
        $beforeCount = $commodity->totalCountByWarehouse($warehouseId);
        // 可扣减的库存
        $totalCount = 0;
        $items = BulkWarehouseStorage::getOrderedContainers($commodityId, $warehouseId, false);
        foreach ($items as $item) {
            $totalCount += $item->mounted_count;
        }

        if ($needCount > $totalCount) {
            throw new LogicException("商品实际库存不足");
        }

        $remainNeedCount = $needCount;

        // 按tracking items逐订单弃置
        \DB::transaction(function () use ($discardOrderId, $items, $remainNeedCount, $warehouseId, $needCount, $beforeCount) {
            try {
                $containerIds = [];
                foreach ($items as $item) {
                    // 该位置扣完之后还剩下多少
                    $itemRemainCount = $item->mounted_count - $remainNeedCount;
                    $box = $item->box;
                    $containerId = $box->container_id;
                    $containerIds[] = $containerId;
                    /** @var BulkWarehouseStorage $container */
                    $container = BulkWarehouseStorage::find($containerId);
                    $commodity = $item->commodity;

                    $logMeta = [
                        'change-type' => 'discard',
                        'container_id' => $container->container_id,
                        'box_id' => $box->id,
                        'box_item_id' => $item->id,
                        'commodity_id' => $item->commodity_id,
                        'discard_id' => $discardOrderId,
                    ];

                    $logger = new BulkWarehouseInventoryLogger();
                    $logger->setBulkCommodity($commodity);
                    $logger->setMeta($logMeta);
                    $logger->setWarehouseId($warehouseId);
                    $logger->setContainerId($box->container_id);
                    $logger->setContainers($container->container_id);

                    // 满足扣减条件
                    if ($itemRemainCount >= 0) {
                        $logMeta['count'] = $remainNeedCount;
                        $logMeta['before_count'] = $item->mounted_count;
                        $logMeta['after_count'] =
                        $item->mounted_count - $remainNeedCount;
                        $logger->setDeduceQuantity($remainNeedCount);
                        $logger->setBeforeQuantity($beforeCount);
                        $logger->setMeta($logMeta);
                        $logBuilder = new BulkCommodityDiscardLogBuilder();
                        $logBuilder->setChangedLog($logger);
                        $logBuilder->saveLog();


                        $item->mounted_count -= $remainNeedCount;
                        $item->save();

                        // 当前位置扣完 要释放号码
                        if ($itemRemainCount == 0) {
                            $box->tryRelease();
                        }

                        $container->tryRelease();

                        BulkCommodityDiscardRecord::create([
                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
                                $item->commodity->user_id
                            ),
                            'user_id' => $item->commodity->user_id,
                            'barCode' => $item->commodity->barCode,
                            'warehouse_id' => $warehouseId,
                            'container' => $container->container_id,
                            'tracking' => $box->tracking_no,
                            'number' => $remainNeedCount,
                        ]);

                        break;
                    } else {
                        //扣完当前位置
                        $logMeta['count'] = $item->mounted_count;
                        $logMeta['before_count'] = $item->mounted_count;
                        $logMeta['after_count'] = 0;

                        $logger->setDeduceQuantity($item->mounted_count);
                        $logger->setBeforeQuantity($beforeCount);
                        $logger->setMeta($logMeta);
                        $logBuilder = new BulkCommodityDiscardLogBuilder();
                        $logBuilder->setChangedLog($logger);
                        $logBuilder->saveLog();

                        $beforeCount -= $item->mounted_count;
                        $item->mounted_count = 0;
                        $item->save();
                        $box->tryRelease();

                        $remainNeedCount = -$itemRemainCount;
                        $container->tryRelease();

                        BulkCommodityDiscardRecord::create([
                            'entry_id' => BulkCommodityDiscardRecord::createEntryId(
                                $item->commodity->user_id
                            ),
                            'user_id' => $item->commodity->user_id,
                            'barCode' => $item->commodity->barCode,
                            'warehouse_id' => $warehouseId,
                            'container' => $container->container_id,
                            'tracking' => $box->tracking_no,
                            'number' => $logMeta['count'],
                        ]);
                        continue;
                    }
                }

                $commodity->deduceWarehouseMountedCount($needCount, $warehouseId);
            } catch (\Exception $exception) {
                throw new InventoryException($exception->getMessage());
            }
        });
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-commodities.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        self::creating(function ($model) {
            RobotTrait::checkBarcodeIsReserve($model->barCode);
        });
        self::updating(function ($model) {
            RobotTrait::checkBarcodeIsReserve($model->barCode);
        });
        self::observe(UserDisableObserver::class);
    }
    /**
     * 获取换标费（大转小）折扣
     */
    public function getChangeBarcodeDiscount($warehouseId)
    {
        return $this->user->getDiscount(
            $warehouseId,
            UserPanelService::NAME_CHANGE_BARCODE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
    /**
     * 校验是否是当前仓库首次上架
     */
    public function isFirstEntry($warehouseId)
    {
        if (BulkWarehouseEntryBoxItem::where('commodity_id', $this->id)->count() < 1) {
            return true;
        }
        $itemTableName = (new BulkWarehouseEntryBoxItem())->getTable();
        $boxTableName = (new BulkWarehouseEntryBox())->getTable();
        $entryTableName = (new BulkWarehouseEntry())->getTable();
        return DB::table($itemTableName)
                ->join($boxTableName, $itemTableName . '.box_id', '=', $boxTableName . '.id')
                ->join($entryTableName, $boxTableName . '.entry_id', '=', $entryTableName . '.id')
                ->where($itemTableName . '.commodity_id', $this->id)
                ->where($entryTableName . '.warehouse_id', $warehouseId)
                ->where($entryTableName . '.state', WarehouseEntry::STATE_ON_SHELVES)
                ->count() < 1;
    }
}
