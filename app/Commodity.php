<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Interfaces\PrintAble;
use Illuminate\Database\Eloquent\SoftDeletes;
use zgldh\QiniuStorage\QiniuStorage;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Inventory\CurrentWarehouse;
use App\Services\Inventory\WarehouseManager;
use App\Services\ERP\MaBangService;

/**
 * App\Commodity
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
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $lower_than
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $category_name
 * @property-read mixed $image_url
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseHandleItem[] $handleItems
 * @property-read int|null $handle_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageRake[] $rack
 * @property-read int|null $rack_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageStack[] $stack
 * @property-read int|null $stack_count
 * @property-read \App\User $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\CommodityWarehouse[] $warehouses
 * @property-read int|null $warehouses_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity bySKU($SKU)
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\Commodity onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereBarCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereDeclareChineseName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereDeclareEnglishName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereDeclareValue($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereHasBattery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereHeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereHsCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereLength($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereLowerThan($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity wherePlatformSKU($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereProvenance($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereSKU($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereSortingCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity whereWidth($value)
 * @method static \Illuminate\Database\Query\Builder|\App\Commodity withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Commodity withoutDisabled()
 * @method static \Illuminate\Database\Query\Builder|\App\Commodity withoutTrashed()
 * @mixin \Eloquent
 */
class Commodity extends AppModel implements PrintAble, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes, CurrentWarehouse;

    private $chargeManager = null;
    private $inventoryManager = null;

    public $transferCount = 0;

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
        'SKU' => 'required|letters|unique:commodities',
        'declareEnglishName' => 'required',
        'declareChineseName' => 'required',
        'declareValue' => 'required|numeric',
        'weight' => 'required|numeric',
        'length' => 'required|numeric',
        'height' => 'required|numeric',
        'width' => 'required|numeric',
    ];

    protected $hidden = ['stack', 'rack'];

    protected $appends = ['imageUrl'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function warehouses()
    {
        return $this->hasMany(CommodityWarehouse::class);
    }

    public function handleItems()
    {
        return $this->morphMany(WarehouseHandleItem::class, 'handleable');
    }

    public function rack()
    {
        return $this->hasMany(
            WarehouseStorageRake::class,
            'commodity_id',
            'id'
        );
    }

    public function stack()
    {
        return $this->hasMany(
            WarehouseStorageStack::class,
            'commodity_id',
            'id'
        );
    }

    public function rackByWarehouse($warehouseId)
    {
        return $this->rack()
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function stackByWarehouse($warehouseId)
    {
        return $this->stack()
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function barCodeFromUser()
    {
        return false;
    }

    public function fillBarCode()
    {
        $this->barCode = static::calcBarCode($this->user_id);
        $this->save();
    }

    public function fillWarehouse()
    {
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $this->warehouses()->create([
                'warehouse_id' => $warehouse->id,
                'sorting_count' => 0,
            ]);
        }
    }

    public function scopeWithoutDisabled($query)
    {
        return $query->where('state', 'enabled');
    }

    public function scopeBySKU($query, $SKU)
    {
        return $query
            ->where('SKU', 'like', '%' . $SKU . '%')
            ->orWhere('barCode', 'like', '%' . $SKU . '%');
    }

    public function getImageUrlAttribute()
    {
        if (isset($this->attributes['image'])) {
            return QiniuStorage::disk('qiniu')->downloadUrl(
                $this->attributes['image']
            );
        } else {
            return null;
        }
    }

    public function getCategoryNameAttribute()
    {
        if (isset($this->attributes['category_id'])) {
            return $this->category()['chinese_name'];
        } else {
            return null;
        }
    }

    public static function calcBarCode($user_id)
    {
        $namespace = 'commodity' . $user_id;

        $id = str_pad(Incrementer::nextVal($namespace), 5, '0', STR_PAD_LEFT);

        return $user_id . $id;
    }

    public function weightOz()
    {
        return (new WeightConverter($this->weight, 'g'))->getWeightInUnit('oz');
    }

    public function category()
    {
        $category_id = $this->category_id;

        return collect(config('commodity_categories'))
            ->filter(function ($category) use ($category_id) {
                return $category_id == $category['id'];
            })
            ->first();
    }

    public function inventoryToDescription($warehouseId)
    {
        $desc = '';

        $rack = $this->rackByWarehouse($warehouseId);
        if ($rack) {
            $desc .= $rack->container_id;
        }

        return $desc;
    }

    /**
     * 计算体积
     */
    public function volume($unit = 'in')
    {
        $height = (new DimensionConverter(
            $this->height,
            'cm'
        ))->getDimensionInUnit($unit);
        $width = (new DimensionConverter(
            $this->width,
            'cm'
        ))->getDimensionInUnit($unit);
        $length = (new DimensionConverter(
            $this->length,
            'cm'
        ))->getDimensionInUnit($unit);
        $volume = $height * $width * $length;

        // 如果体积为0
        if ($volume == 0) {
            return 1;
        }

        return $volume;
    }

    /**
     * 增加库存数量
     */
    public function addCount(
        $count,
        $changeMethod,
        $warehouseId,
        $remark = null
    ) {
        $manager = new WarehouseManager();
        $manager->putAway($this->id, $warehouseId, $count, $changeMethod);
    }

    /**
     * 减少库存
     * @param $count
     * @param $changeMethod
     * @param null $remark
     * @throws InventoryException
     */
    public function deduceCount(
        $count,
        $changeMethod,
        $warehouseId,
        $remark = null
    ) {
        if ($count > $this->totalCountByWarehouse($warehouseId)) {
            throw new InventoryException('库存不足');
        }

        $manager = new WarehouseManager();
        $manager->outbound(
            $this->id,
            $warehouseId,
            $count,
            $changeMethod,
            $remark
        );
    }

    public function shippingCount($warehouseId = null)
    {
        $count = 0;
        $items = WarehouseEntryBoxItem::where('commodity_id', $this->id)->get();
        foreach ($items as $item) {
            $entry = $item->box->entry;
            if ($entry && $entry->state == 'shipping') {
                if ($warehouseId && $entry->warehouse_id != $warehouseId) {
                    continue;
                }
                $count += $item->count;
            }
        }

        return $count;
    }

    public function sortingCountByWarehouse($warehouseId)
    {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
        }

        return $warehouse->sorting_count ?? 0;
    }

    public function sortingCount()
    {
        $sum = 0;
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $sortingCount = $this->sortingCountByWarehouse($warehouse->id);
            if ($sortingCount) {
                $sum += $sortingCount->count ?? 0;
            }
        }

        return $sum;
    }

    public function totalCountByWarehouse($warehouseId)
    {
        return $this->stackCountByWarehouse($warehouseId) +
            $this->rackCountByWarehouse($warehouseId);
    }

    public function totalCount()
    {
        $sum = 0;
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $sum += $this->totalCountByWarehouse($warehouse->id);
        }
        return $sum;
    }

    public function stackCountByWarehouse($warehouseId)
    {
        $stack = $this->stackByWarehouse($warehouseId);
        if ($stack) {
            return $stack->count ?? 0;
        }

        return 0;
    }

    public function stackCount()
    {
        $sum = 0;
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $stack = $this->stackByWarehouse($warehouse->id);
            if ($stack) {
                $sum += $stack->count ?? 0;
            }
        }

        return $sum;
    }

    public function rackCountByWarehouse($warehouseId)
    {
        $rack = $this->rackByWarehouse($warehouseId);
        if ($rack) {
            return $rack->count ?? 0;
        }

        return 0;
    }

    public function rackCount()
    {
        $sum = 0;
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $rack = $this->rackByWarehouse($warehouse->id);
            if ($rack) {
                $sum += $rack->count ?? 0;
            }
        }

        return $sum;
    }

    public function stackContainerIdByWarehouse($warehouseId)
    {
        $stack = $this->stackByWarehouse($warehouseId);
        if ($stack) {
            return $stack->container_id;
        }

        return null;
    }

    public function stackContainerId()
    {
        $containers = [];
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $stack = $this->stackByWarehouse($warehouse->id);
            if ($stack) {
                $containers[] = $stack->container_id;
            }
        }

        return implode(", ", $containers);
    }

    public function rackContainerIdByWarehouse($warehouseId)
    {
        $rack = $this->rackByWarehouse($warehouseId);
        if ($rack) {
            return $rack->container_id;
        }

        return null;
    }

    public function rackContainerId()
    {
        $containers = [];
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $rack = $this->rackByWarehouse($warehouse->id);
            if ($rack) {
                $containers[] = $rack->container_id;
            }
        }

        return implode(", ", $containers);
    }

    public function addSortingCount($count, $warehouseId)
    {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
        }

        $warehouse->sorting_count += $count;
        $warehouse->save();
    }

    public function deduceSortingCount($count, $warehouseId)
    {
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (!$warehouse) {
            throw new LogicException("仓库{$warehouseId}未找到产品{$this->id}");
        }

        $warehouse->sorting_count -= $count;
        if ($warehouse->sorting_count < 0) {
            $warehouse->sorting_count = 0;
        }
        $warehouse->save();
    }

    public function printBarCode()
    {
        return $this->barCode;
    }

    public function printLine1()
    {
        return $this->barCode;
    }

    public function printLine2()
    {
        return $this->declareChineseName;
    }

    public static function changeAbleColumns()
    {
        return [
            'SKU',
            'declareEnglishName',
            'declareChineseName',
            'description',
            'declareValue',
            'weight',
            'height',
            'width',
            'length',
            'platformSKU',
            'hsCode',
            'provenance',
            'hasBattery',
            'image',
            'url',
            'category_id',
            'user_id',
            'warehouse_id',
        ];
    }

    // 小转大
    public function toBulkCommodity($changeCount, $warehouseId, $bulkCommodity)
    {
        \DB::transaction(function () use (
            $changeCount,
            $warehouseId,
            $bulkCommodity
        ) {
            $this->transferCount = $changeCount;

            // 保存价目明细
            $chargeManager = $this->getChargeManager();
            $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);

            // 转移库存，扣减一般库存，增加大宗库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY
            );
            $inventoryManager->setBulkCommodity($bulkCommodity);
            $inventoryManager->setExternalData([
                'warehouse_id' => $warehouseId,
            ]);
            $inventoryManager->doInventory();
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
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => new Services\Inventory\Manager\CommodityManager(
                $this
            ),
            InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => new Services\Inventory\Manager\WarehouseEntryManager(
                $this
            ),
            InventoryLog::CHANGE_METHOD_RETURN_ORDER => new Services\Inventory\Manager\ReturnOrderManager(
                $this
            ),
            InventoryLog::CHANGE_METHOD_RETURN_CLAIM => new Services\Inventory\Manager\ReturnOrderClaimManager(
                $this
            ),
        ];
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\CommodityManager(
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

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.commodities.full-access",
            $currentWarehouse
        );
    }

    public function hasWarehouseDataAccess()
    {
        return true;
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        self::created(function ($model) {
            if (!$model->barCode) {
                $model->fillBarCode();
            }

            if ($model->warehouses() && $model->warehouses->isEmpty()) {
                $model->fillWarehouse();
            }

            // 创建产品后，推送该产品信息到马帮
            if ($model->user->erp_access_token && $model->user->erp_name == User::ERP_MABANG) {
                $mabangService = new MaBangService();
                $mabangService->sendHwcProduct($model->user, [$model]);
            }
        });
    }
}
