<?php

namespace App;

use App\Exceptions\LogicException;
use App\Exceptions\InventoryException;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\ChargeManager;
use Carbon\Carbon;

/**
 * App\BulkCommodity
 *
 * @property int $id
 * @property string $SKU
 * @property string|null $barCode
 * @property string $declareEnglishName
 * @property string $declareChineseName
 * @property string|null $description
 * @property float $declareValue
 * @property float $weight
 * @property float $width
 * @property float $height
 * @property float $length
 * @property string|null $platformSKU
 * @property string|null $hsCode
 * @property string|null $provenance
 * @property bool|null $hasBattery
 * @property string $state
 * @property string|null $image
 * @property string|null $url
 * @property int|null $category_id
 * @property int $sorting_count
 * @property int $user_id
 * @property int $storage_count
 * @property string|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $lower_than
 * @property int $return_scan
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property mixed $bar_code
 * @property-read mixed $category_name
 * @property-read mixed $image_url
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseHandleItem[] $handleItems
 * @property-read int|null $handle_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ModelLog[] $logs
 * @property-read int|null $logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageRake[] $rack
 * @property-read int|null $rack_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $returnBoxItem
 * @property-read int|null $return_box_item_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageStack[] $stack
 * @property-read int|null $stack_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkStorageBoxItem[] $storageItems
 * @property-read int|null $storage_items_count
 * @property-read \App\User $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkCommodityWarehouse[] $warehouses
 * @property-read int|null $warehouses_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity bySKU($SKU)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereBarCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereDeclareChineseName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereDeclareEnglishName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereDeclareValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereHasBattery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereHsCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereLowerThan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity wherePlatformSKU($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereProvenance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereReturnScan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereSKU($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereSortingCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereStorageCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity whereWidth($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\BulkCommodity withoutDisabled()
 * @mixin \Eloquent
 */
class BulkCommodity extends Commodity implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    private $chargeManager = null;
    private $inventoryManager = null;
    public $transferCount = 0;

    protected $table = 'bulk_commodities';

    protected $appends = [];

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
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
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
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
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
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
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
            throw new LogicException("不存在的产品[{$commodityId}]");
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
