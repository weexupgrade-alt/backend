<?php

namespace App;

use App\Exceptions\LogicException;
use App\Exceptions\InventoryException;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\ChargeManager;
use Carbon\Carbon;

class BulkCommodity extends Commodity implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    private $chargeManager = null;
    private $inventoryManager = null;
    public $transferCount = 0;

    protected $table = 'bulk_commodities';

    protected $appends = ['imageUrl'];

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
        'SKU' => 'required|letters',
        'declareEnglishName' => 'required',
        'declareChineseName' => 'required',
        'declareValue' => 'required|numeric',
        'weight' => 'required|numeric',
        'length' => 'required|numeric',
        'height' => 'required|numeric',
        'width' => 'required|numeric',
    ];

    public function warehouses()
    {
        return $this->hasMany(BulkCommodityWarehouse::class, 'commodity_id');
    }

    public function logs()
    {
        return $this->morphMany(ModelLog::class, 'logable');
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
                'storage_count' => 0,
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

    public function fixWidthLengthHeightWeight(
        $length,
        $height,
        $width,
        $weight
    ) {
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

    // 库存变更记录
    public function logStorageChange(
        $meta,
        $beforeCount,
        $newCount,
        $warehouseId
    ) {
        $this->logs()->save(
            ModelLog::build(
                'bulk-commodity-storage-change',
                array_merge(
                    [
                        'commodity_id' => $this->id,
                        'before_count' => $beforeCount,
                        'after_count' => $newCount,
                    ],
                    $meta
                ),
                $warehouseId
            )
        );
    }

    // 增加库存
    public function putAway($count, $warehouseId, $meta = [], $logger = true)
    {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }

        $beforeCount = $warehouse->storage_count ?? 0;
        $newCount = $beforeCount + $count;

        $warehouse->storage_count = $newCount;
        $warehouse->save();

        if (!$logger) {
            return;
        }

        $this->logStorageChange($meta, $beforeCount, $newCount, $warehouseId);
    }

    // 减少库存
    public function deduceStorage(
        $count,
        $warehouseId,
        $meta = [],
        $logger = true
    ) {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }

        $beforeCount = $warehouse->storage_count ?? 0;
        $newCount = $beforeCount - $count;

        $warehouse->storage_count = $newCount;
        $warehouse->save();

        if (!$logger) {
            return;
        }

        $this->logStorageChange($meta, $beforeCount, $newCount, $warehouseId);
    }

    public function storagesWithOrderBy($warehouseId, $pickBefore = null)
    {
        $items = collect([]);

        if (is_null($pickBefore)) {
            $pickBefore = Carbon::now();
        }

        $sources = BulkWarehouseStorage::outboundOrderBySource();
        $query = BulkStorageBoxItem::query()
            ->join(
                'bulk_storage_boxes',
                'bulk_storage_box_items.box_id',
                '=',
                'bulk_storage_boxes.id'
            )
            ->join(
                'bulk_warehouse_storages',
                'bulk_storage_boxes.container_id',
                '=',
                'bulk_warehouse_storages.id'
            )
            ->select(
                'bulk_storage_box_items.*',
                'bulk_warehouse_storages.container_id',
                'bulk_warehouse_storages.source'
            )
            ->where('bulk_warehouse_storages.warehouse_id', $warehouseId)
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->where('bulk_storage_box_items.created_at', '<=', $pickBefore) // 提拣货物最后更新时间必须早于该订单最早可打印拣货单的时间
            ->orderBy('bulk_warehouse_storages.numeric_container_id', 'asc')
            ->orderBy('id', 'desc');

        // 小转大，大宗头程，退仓扫描 按顺序提取
        foreach ($sources as $source) {
            $sourceQuery = clone $query;
            $sourceItems = $sourceQuery
                ->whereHas('box.container', function ($query) use ($source) {
                    return $query
                        ->where('source', $source)
                        ->where('type', BulkWarehouseStorage::TYPE_BOX);
                })
                ->get();
            if ($sourceItems->isNotEmpty()) {
                $items = $items->merge($sourceItems);
            }
        }

        // 卡车批次 提取
        $truckQuery = clone $query;
        $truckItems = $truckQuery
            ->whereHas('box.container', function ($query) {
                return $query->where('type', BulkWarehouseStorage::TYPE_TRUCK);
            })
            ->get();
        if ($truckItems->isNotEmpty()) {
            $items = $items->merge($truckItems);
        }

        return $items;
    }

    public function storageByWarehouseId($warehouseId)
    {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }

        return $warehouse;
    }

    public function storageCountByWarehouseId($warehouseId)
    {
        $warehouse = $this->storageByWarehouseId($warehouseId);
        return $warehouse->storage_count ?? 0;
    }

    // 实际库存总数
    public function warehouseStorageCount($warehouseId)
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
    public function toCommodity($changeCount, $warehouseId, $commonCommodity)
    {
        \DB::transaction(function () use (
            $changeCount,
            $warehouseId,
            $commonCommodity
        ) {
            $this->transferCount = $changeCount;

            // 保存价目明细
            $chargeManager = $this->getChargeManager();
            $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);

            // 转移库存，扣减大宗库存，增加一般库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY
            );
            $inventoryManager->setCommodity($commonCommodity);
            $inventoryManager->setExternalData([
                'warehouse_id' => $warehouseId,
            ]);
            $inventoryManager->doInventory();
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
                $errorCommodity = static::query()
                    ->where('barCode', $this->barCode)
                    ->where(
                        'warehouse_id',
                        $entryError->storageBox->container->warehouse_id
                    )
                    ->first();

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

                // 占用储位，储位下的tracking
                BulkWarehouseStorage::putAway($warehouseBox);

                // 货物库存增加
                $this->putAway($entryError->count, $warehouseId, [
                    'action' => 'error-commodity-barcode-matched',
                ]);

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
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY => new Services\Inventory\Manager\BulkCommodityManager(
                $this
            ),
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => new Services\Inventory\Manager\ReturnPlanErrorManager(
                $this
            ),
        ];
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\BulkCommodityManager(
                $this
            );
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
    public static function discard($commodityId, $warehouseId, $needCount)
    {
        $commodity = BulkCommodity::find($commodityId);
        if (!$commodity) {
            throw new LogicException(__("exceptions.commodity-not-found", ['commodityId' => $commodityId]));
        }

        $items = $commodity->storagesWithOrderBy($warehouseId);

        $totalCount = 0;

        foreach ($items as $item) {
            $totalCount += $item->mounted_count;
        }

        if ($needCount > $totalCount) {
            return;
        }

        $remainNeedCount = $needCount;

        // 按tracking items逐订单弃置
        \DB::transaction(function () use (
            $items,
            $remainNeedCount,
            $warehouseId
        ) {
            try {
                $containerIds = [];
                foreach ($items as $item) {
                    // 该位置扣完之后还剩下多少
                    $itemRemainCount = $item->mounted_count - $remainNeedCount;
                    $box = $item->box;
                    $containerId = $box->container_id;
                    $containerIds[] = $containerId;
                    $container = BulkWarehouseStorage::find($containerId);

                    $log = new ModelLog();
                    $log->warehouse_id = $warehouseId;

                    $logMeta = [
                        'change-type' => 'discard',
                        'container_id' => $container->container_id,
                        'box_id' => $box->id,
                        'box_item_id' => $item->id,
                        'commodity_id' => $item->commodity_id,
                    ];

                    $log->event = 'bulk-storage-change';

                    // 满足扣减条件
                    if ($itemRemainCount >= 0) {
                        $logMeta['count'] = $remainNeedCount;
                        $logMeta['before_count'] = $item->mounted_count;
                        $logMeta['after_count'] =
                            $item->mounted_count - $remainNeedCount;
                        $log->meta = $logMeta;
                        $container->logs()->save($log);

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
                        $log->meta = $logMeta;
                        $container->logs()->save($log);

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
}
