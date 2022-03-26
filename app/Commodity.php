<?php

namespace App;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Interfaces\PrintAble;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\ERP\MaBangService;
use App\Services\Inventory\CurrentWarehouse;
use App\Services\Inventory\WarehouseManager;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class Commodity extends AppModel implements PrintAble, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes, CurrentWarehouse;
    use HasSnowflakePrimary;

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
        'SKU' => 'required|letters|max:20|unique:commodities',
        'declareEnglishName' => 'required',
        'declareChineseName' => 'required',
        'declareValue' => 'required|numeric',
        'weight' => 'required|numeric',
        'length' => 'required|numeric',
        'height' => 'required|numeric',
        'width' => 'required|numeric',
    ];

    protected $hidden = ['stacks', 'racks'];

    protected $appends = ['imageUrl'];

    protected static $miniPool = [];
    //项目中有一些地方需要批量根据商品id获取商品的SKU等，所以用这个提高批量读取效率。
    public static function miniSingleton($id)
    {
        if (!array_key_exists($id, static::$miniPool)) {
            //Helper::logTest('LOAD COM', [$id, static::class, json_encode(static::$miniPool)]);
            $instance = static::withTrashed()
                ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
                ->setEagerLoads([])
                ->selectRaw('"SKU"')
                ->where('id', $id)
                ->first();
            if ($instance) $instance->setAppends([]);
            static::$miniPool[$id] = $instance;
        }
        return static::$miniPool[$id];
    }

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

    public function entryBoxItems()
    {
        return $this->hasMany(WarehouseEntryBoxItem::class);
    }

    public function racks()
    {
        return $this->hasMany(WarehouseStorageRake::class, 'commodity_id', 'id');
    }

    public function stacks()
    {
        return $this->hasMany(WarehouseStorageStack::class, 'commodity_id', 'id');
    }

    public function warehouseStorage()
    {
        return $this->hasMany(WarehousesStorage::class, 'commodity_id', 'id');
    }

    public function storageByWarehouse($warehouseId)
    {
        return $this->warehouseStorage()
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function rackByWarehouse($warehouseId)
    {
        return $this->racks()
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function stackByWarehouse($warehouseId)
    {
        return $this->stacks()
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
        return $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
    }

    public function getImageUrlAttribute()
    {
        $originUrl = null;

        if (isset($this->attributes['image']) && $this->attributes['image']) {
            $originUrl = Helper::ossUrl($this->attributes['image']);
        }

        return $originUrl;
    }

    public function getCategoryNameAttribute()
    {
        if (isset($this->attributes['category_id'])) {
            return $this->category()['chinese_name'];
        } else {
            return null;
        }
    }

    public function getDeclareNameAttribute()
    {
        return \App::getLocale() == 'zh_CN' ? $this->declareChineseName : $this->declareEnglishName;
    }

    public function setDeclareEnglishNameAttribute($value)
    {
        $this->attributes['declareEnglishName'] = str_replace("'", "’", trim($value));
    }

    public function setDeclareChineseNameAttribute($value)
    {
        $this->attributes['declareChineseName'] = str_replace("'", "’", trim($value));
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

        $storage = $this->storageByWarehouse($warehouseId);
        if ($storage) {
            $desc .= $storage->container_id;
        }
        return $desc;
    }

    /**
     * 计算体积
     */
    public function volume($unit = 'in', $prec = 1)
    {
        $height = (new DimensionConverter($this->height, 'cm'))->getDimensionInUnit($unit, $prec);
        $width = (new DimensionConverter($this->width, 'cm'))->getDimensionInUnit($unit, $prec);
        $length = (new DimensionConverter($this->length, 'cm'))->getDimensionInUnit($unit, $prec);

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
        return $manager->putAway($this->id, $warehouseId, $count, $changeMethod);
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
        return $manager->outbound(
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
        $sum = 0;
        $query  =  $this->warehouseStorage()->where('warehouse_id', $warehouseId);

        $res = $query->get();
        foreach ($res as $val) {
            if ($val) {
                $sum +=  $val->storageCommidty->where('warehouse_id', $warehouseId)->sum('mounted_count');
            }
        }
        return $sum;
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


    public function storageContainerId()
    {
        $containers = [];
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $storage = $this->storageByWarehouse($warehouse->id);
            if ($storage) {
                $containers[] = $storage->container_id;
            }
        }

        return implode(", ", $containers);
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
        DB::beginTransaction();
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if (!$warehouse) {
            throw new LogicException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }

        $warehouse->sorting_count += $count;
        $warehouse->save();
        DB::commit();
    }

    public function deduceSortingCount($count, $warehouseId)
    {
        DB::beginTransaction();
        $warehouse = $this->warehouses()
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate()
            ->first();

        if (!$warehouse) {
            throw new LogicException(__("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }

        $warehouse->sorting_count -= $count;
        if ($warehouse->sorting_count < 0) {
            $warehouse->sorting_count = 0;
        }
        $warehouse->save();
        DB::commit();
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
        \DB::transaction(function () use ($changeCount, $warehouseId, $bulkCommodity) {
            $this->transferCount = $changeCount;

            // 转移库存，扣减一般库存，增加大宗库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY
            );
            $inventoryManager->setBulkCommodity($bulkCommodity);
            $inventoryManager->setExternalData(['warehouse_id' => $warehouseId,]);
            $inventoryManager->doInventory();

            // 保存价目明细
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $warehouseId,]);
            $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);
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
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => new Services\Inventory\Manager\CommodityManager($this),
            InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => new Services\Inventory\Manager\WarehouseEntryManager($this),
            InventoryLog::CHANGE_METHOD_RETURN_ORDER => new Services\Inventory\Manager\ReturnOrderManager($this),
            InventoryLog::CHANGE_METHOD_RETURN_CLAIM => new Services\Inventory\Manager\ReturnOrderClaimManager($this),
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

    /**
     * 通过长宽高重量来获取当前货物类型
     */
    public function getCommodityType()
    {
        $types = config('commodity_type');
        $lengthIndex = null;
        $widthIndex = null;
        $heightIndex = null;
        $weightIndex = null;

        list($commodityLengh, $commodityWdith, $commodityHeight) = collect([$this->length, $this->width, $this->height])->sortDesc();

        foreach ($types as $index => $type) {
            if ($commodityLengh > $type['length'][0] && $commodityLengh <= $type['length'][1]) {
                $lengthIndex = $index;
            }
            if ($commodityWdith > $type['width'][0] && $commodityWdith <= $type['width'][1]) {
                $widthIndex = $index;
            }
            if ($commodityHeight > $type['height'][0] && $commodityHeight <= $type['height'][1]) {
                $heightIndex = $index;
            }
            if ($this->weight > $type['weight'][0] && $this->weight <= $type['weight'][1]) {
                $weightIndex = $index;
            }
        }

        //如果任意一个没有匹配到，则触发异常
        if ($lengthIndex === null || $widthIndex === null || $heightIndex === null || $weightIndex === null) {
            Helper::writeLog('commodity-type-error', json_encode(array($this->id, $this->length, $this->width, $this->height, $this->weight)));
            throw new LogicException('长宽高重量无法匹配到货物类型，请检查是是否填写正确');
        }

        $typeIndex = max($lengthIndex, $widthIndex, $heightIndex, $weightIndex);
        return $types[$typeIndex]['short_name'];
    }
}
