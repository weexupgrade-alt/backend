<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\Manager\BulkReturnErrorMatchedManager;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\RobotTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    protected $table = 'v2_commodities';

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
        /**
         * app/Http/Controllers/Traits/CommoditiesController.php
         * app/Services/ExcelReader/BulkCommodityReader.php
         * 中对 barCode 的校验添加了唯一性检查
         */
        'barCode' => ['required','letters','min:5','max:35'], // 涉及唯一性检查，修改时需要注意
        'SKU' => ['required','letters','min:5','max:35'],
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
     * 可以传入 $area 参数，统计指定区域（流通区、密集区）的库存
     */
    public function warehouseMountedCountRealTimeByType($warehouseId, $isTransport = false, $area = null)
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
            ->whereHas('box.container', function ($query) use ($container_type, $warehouseId, $area) {
                return $query->where('warehouse_id', $warehouseId)
                    ->whereIn('type', $container_type)
                    ->when($area, function ($query) use ($area) {
                        return $query->where('storage_area', $area);
                    });
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->sum('mounted_count');
    }

    /**
     * 统计非转运储位的实时库存
     * @param $warehouseId
     * @return int
     * 可以传入 $area 参数，统计指定区域（流通区、密集区）的库存
     */
    public function warehouseNotTransportMountedCountRealTime($warehouseId, $area = null)
    {
        return $this->warehouseMountedCountRealTimeByType($warehouseId, false, $area);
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
    public function toCommodity($changeCount, $warehouseId, $commonCommodity, $shelvesData, $taskId)
    {
        $now = Carbon::now();
        \DB::transaction(function () use ($changeCount, $warehouseId, $commonCommodity, $shelvesData, $now, $taskId) {
            $this->transferCount = $changeCount;

            // 创建批次信息
            $storageBatch = new WarehousesPutStorageBatch();
            $storageBatch->user_id = $commonCommodity->user_id;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY;
            $storageBatch->source_id = $commonCommodity->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            // 转移库存，扣减大宗库存，增加一般库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY
            );
            $inventoryManager->setCommodity($commonCommodity);
            $inventoryManager->setExternalData([
                'warehouse_id' => $warehouseId,
                'shelvesData' => $shelvesData,
                'storageBatch' => $storageBatch,
                'source_id' => $taskId,
                'now' => $now,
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

                $warehouseBox->setMeta('storageBatch', $storageBatch);
                $warehouseBox->setMeta('commodity', $errorCommodity);

                $inventoryManager = new BulkReturnErrorMatchedManager($warehouseBox);
                $logMeta['storageBatch'] = $storageBatch->id;
                $logMeta['action'] = 'error-commodity-barcode-matched';
                $inventoryManager->setMeta($logMeta);
                $inventoryManager->doInventory();

                // 异常货物转为正常货物, 该barcode不再属于异常货物
                $entryError->delete();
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
            InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => new Services\Inventory\Manager\BulkWarehouseEntryManager($this),
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY => new Services\Inventory\Manager\BulkScatteredPutAwayManager($this),
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => new Services\Inventory\Manager\ReturnPlanEntryManager($this),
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
            self::watchPropertyChange($model);
        });
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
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

    /**
     * user
     * @return BelongsTo
     */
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

    public static function getOutboundAreaStatic($commodityId, $warehouseId)
    {
        $area = WarehouseCommoditiesArea::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        return $area ? $area->storage_area : null;
    }

    public static function updateOutboundAreaStatic($commodityId, $warehouseId, $newValue)
    {
        if (!in_array($newValue, [Warehouse::AREA_RACK, Warehouse::AREA_STACK])) {
            return ;
        }
        $area = WarehouseCommoditiesArea::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        if (!$area) {
            throw new LogicException("找不到商品{$commodityId}在仓库{$warehouseId}的发货区域");
        }
        $area->storage_area = $newValue;
        $area->save();
    }

    /**
     * 根据仓库id，获得某个产品的发货区域
     */
    public function getOutboundArea($warehouseId)
    {
        return self::getOutboundAreaStatic($this->id, $warehouseId);
    }


    /**
     * @param $count
     * @param $warehouseId
     * @param $throw
     * @return bool
     * @throws LogicException
     * 判断大宗非转运库存，能否出库对应的数量
     * 既考虑：sorting_count 的锁定，也考虑：backlogs 的锁定
     */
    public function canDeduceCount($count, $warehouseId, $throw = true)
    {
        $total = $this->warehouseNotTransportMountedCountRealTime($warehouseId);

        $lockCount = 0;
        $lockCount += $this->sortingCountByWarehouse($warehouseId);

        // 订单锁定数量 + 统计非订单、非补货的锁定数量
        $containers = $this->warehouseStorage()
            ->withoutGlobalScope(DataTypeScope::class)
            ->where('warehouse_id', $warehouseId)->get();
        foreach ($containers as $container) {
            $lockCount += $container->backlogs()
                ->where('commodity_id', $this->id)
                ->whereNotIn('source', [ // 需要排除掉 补货 的方案，因为补货最终补货不会扣减库存
                    WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
                ])
                ->sum('count');
        }

        $availableCount = $total - $lockCount;
        if ($count > $availableCount) {
            $message = "商品 {$this->barCode} 总库存为：$total, 锁定库存为 $lockCount, 需要下架: $count, 无法下架";
            Helper::writeLog('backlog', $message);
            Helper::writeLog('inventory', $message); // 保存一份到 inventory 中，方便查看
            if ($throw) {
                throw new LogicException("商品：{$this->barCode} 可用库存不足（{$availableCount}）");
            }
            return false;
        }
        return true;
    }
}
