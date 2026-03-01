<?php

namespace App;

use App\Auditors\CommodityAuditor;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\TransferException;
use App\Helper;
use App\Interfaces\PrintAble;
use App\Jobs\SfExpress\SfSkuInfoChangePush;
use App\Models\Acl\WarehouseCommodity;
use App\Models\SfExpress\SfCommodity;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Inventory\CurrentWarehouse;
use App\Services\Business\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Business\Inventory\WarehouseManager;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Services\Global\SequinModelGlobalCaching\SequinModelGlobalCacheable;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\RobotTrait;
use App\Traits\HybridPickingTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Commodity
 *
 * @property mixed $declareChineseName
 * @property mixed $declareEnglishName
 * @property mixed $category_id
 * @property mixed $need_measure
 * @property mixed $return_scan
 * @property mixed $weight
 * @property mixed $imageUrl
 * @property mixed $height
 * @property mixed $length
 * @property mixed $width
 * @property mixed $SKU
 * @property mixed $user_id
 * @property mixed $platformBarCodes
 * @property mixed $platformSKUs
 * @property mixed $in_stock_count_detail
 * @property mixed $in_stock_count
 * @property bool $has_container_rack
 * @property mixed $container_rack
 * @property bool $has_container_stack
 * @property int $need_count
 * @property int $shipping_count
 * @property User $user
 * @package App
 * @property int|null $unique_commodity_id
 * @property int $id
 * @property string|null $barCode
 * @property string|null $description
 * @property string|null $declareValue
 * @property string|null $platformSKU
 * @property string|null $hsCode
 * @property string|null $provenance
 * @property bool|null $hasBattery
 * @property string|null $state
 * @property string|null $image
 * @property string|null $url
 * @property int|null $sorting_count
 * @property int|null $deprecated_storage_count
 * @property int|null $lower_than
 * @property string|null $shopify_id
 * @property string|null $merged_at
 * @property int|null $merged_commodity_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\InboundOrderBoxItem[] $entryBoxItems
 * @property-read int|null $entry_box_items_count
 * @property mixed $bar_code
 * @property-read mixed $category_name
 * @property-read mixed $declare_name
 * @property-read mixed $image_url
 * @property-read int|null $handle_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $returnBoxItem
 * @property-read int|null $return_box_item_count
 * @property-write mixed $declare_chinese_name
 * @property-write mixed $declare_english_name
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorageBoxCommodity[] $storageItems
 * @property-read int|null $storage_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseStorage[] $warehouseStorage
 * @property-read int|null $warehouse_storage_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\CommodityWarehouse[] $warehouses
 * @property-read int|null $warehouses_count
 */
class Commodity extends AppModel implements PrintAble, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use CurrentWarehouse;
    use HasSnowflakePrimary;

    use SequinModelGlobalCacheable;

    public const SOURCE_DEVICE = 'device';       // 几何测量设备
    public const SOURCE_MANUAL = 'manual';       // Host 更新
    /**
     * 配置全局缓存查询支持的字段。默认已有主键
     * @var array|string[]|null
     */
    protected array|null $globalCacheKeyColumns = ['barCode', 'SKU'];

//    protected $table = 'v2_commodities';
//    protected $table = 'unique_commodities';
    protected $table = 'commodities';

    protected $chargeManager = null;
    protected $inventoryManager = null;

    public $transferCount = 0;
    public $currency = null;

    public const CONTAINER_SUPPLY_KEY = Helper::REDIS_KEY_PREFIX . 'container_supply';
    public const PROPERTY_WATCH_LOCK_KEY = Helper::REDIS_KEY_PREFIX . 'PROPERTY_CHANGE_LOCK_%s_%s_%d_%d'; // 产品ID，产品属性，原值，变动值

    public static $shouldListenToUpdated = true;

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
        'need_measure' // https://github.com/zipto/backend-app/issues/3271#issuecomment-2472785133
    ];

    // 自定义审计器
    protected $auditDriver = CommodityAuditor::class;

    public static $rules = [
        /**
         * app/Http/Controllers/Traits/CommoditiesController.php
         * 中对 barCode 的校验添加了唯一性检查
         */
        'barCode' => ['nullable', 'letters', 'min:5', 'max:35'], // 涉及唯一性检查，修改时需要注意
        /**
         * app/Http/Controllers/Traits/CommoditiesController.php
         * app/Services/ExcelReader/CommodityReader.php
         * 中对 SKU 的校验添加了唯一性检查
         */
        'SKU' => ['required', 'letters', 'min:5', 'max:35'], // 涉及唯一性检查，修改时需要注意
        'declareEnglishName' => 'required',
        'declareChineseName' => 'required',
        'declareValue' => 'required|numeric',
        'weight' => 'required|numeric|gt:0|between:0,999999.99',
        'length' => 'required|numeric|gt:0',
        'height' => 'required|numeric|gt:0',
        'width' => 'required|numeric|gt:0',
        'category_id' => 'required',
    ];

    protected $appends = ['imageUrl'];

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

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 商品SKU, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->SKU,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    //项目中有一些地方需要批量根据商品id获取商品的SKU等，所以用这个提高批量读取效率。
    public static function miniSingleton($id)
    {
        if (!array_key_exists($id, static::$miniPool)) {
            $instance = static::withTrashed()
                ->withoutGlobalScope(\App\Scopes\DataAccessScope::class)
                ->setEagerLoads([])
                ->select(['SKU', 'barCode'])
                ->where('id', $id)
                ->first();
            if ($instance) {
                $instance->setAppends([]);
            }
            static::$miniPool[$id] = $instance;
        }
        return static::$miniPool[$id];
    }

    public static function watchPropertyChange($commodity)
    {
        $message = "";
        $propertyList = ['weight', 'length', 'width', 'height'];
        foreach ($propertyList as $property) {
            $origin = $commodity->getOriginal($property);
            if ($origin == 0) {
                // 新建的商品，跳过
                continue;
            }
            $changePercent = ($commodity->$property - $origin) / $origin * 100;
            if (abs($changePercent) > 49) {
                $lockTime = 10; // 设置不重复推送的时间
                $lockKey = sprintf(
                    self::PROPERTY_WATCH_LOCK_KEY,
                    $commodity->id,
                    $property,
                    $origin,
                    $commodity->$property
                );// 短时间内，同样产品ID，同属性，同样变动不重复推送
                $lockVal = Redis::get($lockKey);
                if ($lockVal != 1) {
                    Redis::setex($lockKey, $lockTime, 1);
                    $message .= "{$property} 变动 {$changePercent}%, 原值：{$origin}, 变动：{$commodity->$property}" . PHP_EOL;
                }
            }
        }
        if (!empty($message)) {
            $request = request();
            $user = $request->user();
            // @codingStandardsIgnoreStart
            NotifyServer::sendInfo(
                "商品 BarCode:{$commodity->barCode}, SKU:{$commodity->SKU}" . PHP_EOL .
                "请求用户：" . (is_null($user) ? "Console" : "{$user->id}({$user->name})") . PHP_EOL .
                "请求地址：{$request->url()};" . PHP_EOL .
                $message,
                [Feishu::TAG_SYSTEM],
                Feishu::LEVEL_INFO
            );
            // @codingStandardsIgnoreEnd
        }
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
        return $this->hasMany(CommodityWarehouse::class, "commodity_id");
    }

    public function returnBoxItem()
    {
        return $this->hasMany(ReturnPlanEntryBoxItem::class, 'commodity_id');
    }

    /**
     * $storageItems
     * @return HasMany
     */
    public function storageItems()
    {
        return $this->hasMany(WarehouseStorageBoxCommodity::class, 'commodity_id');
    }

    public function entryBoxItems()
    {
        return $this->hasMany(InboundOrderBoxItem::class);
    }

    public function warehouseStorage()
    {
        return $this->hasMany(WarehouseStorage::class, 'commodity_id', 'id');
    }

    public function getBarCodeAttribute()
    {
        return trim($this->attributes['barCode'] ?? '');
    }

    public function setBarCodeAttribute($value)
    {
        $this->attributes['barCode'] = trim($value);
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

    public function getImageUrlAttribute()
    {
        $originUrl = null;

        if (isset($this->attributes['image']) && $this->attributes['image']) {
            $originUrl = Helper::ossUrl($this->attributes['image']);
        }

        return $originUrl;
    }

    /**
     * 保存image字段时，转换为oss相对路径
     * @param $image
     * @return void
     * @deprecated
     */
    public function setImageAttribute($image): void
    {
        $this->attributes['image'] = Helper::ossPath($image);
    }

    public function getCategoryNameAttribute()
    {
        if (isset($this->attributes['category_id'])) {
            return $this->category()['chinese_name'];
        } else {
            return null;
        }
    }

    /**
     * @deprecated 注意：此函数为已过时函数，没有考虑到下架方案，现可以替换为 canDeduce 函数。暂时先保留，需要把所有依赖地方全部改为调用canDeduce 函数再删除掉此函数
     * 非转运储位可用数量：
     * 非转运储位数量 - 分拣中数量
     */
    public function availableCount($warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId);
        return $this->warehouseNotTransportMountedCountRealTime($warehouseId) - $warehouse->sorting_count;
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
     * @param $warehouseId
     * @return int
     * 通过 $isTransport 参数，统计转运 或 非转运的库存
     * 可以传入 $area 参数，统计指定区域（流通区、密集区）的库存
     */
    public function warehouseMountedCountRealTimeByType($warehouseId, $isTransport = false, $area = null)
    {

        return WarehouseStorageBoxCommodity::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->whereHas('box.container', function ($query) use ($isTransport, $warehouseId, $area) {
                return $query->where('warehouse_id', $warehouseId)
                    ->where('is_transport', $isTransport)
                    ->when($area, function ($query) use ($area) {
                        return $query->where('storage_area', $area);
                    });
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->sum('mounted_count');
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
        $item = WarehouseStorageBoxCommodity::query()
            ->whereHas('box', function ($query) {
                return $query->whereNotNull('container_id');
            })
            ->whereHas('box.container', function ($query) use ($warehouseId) {
                return $query->where('warehouse_id', $warehouseId);
            })
            ->where('commodity_id', $this->id)
            ->where('mounted_count', '>', 0)
            ->first();

        $box = WarehouseStorageBox::find($item->box_id);
        return $box->container_id;
    }

    public function fetchReturnPlanEntryError()
    {
        DB::transaction(function () {
            $entryErrors = ReturnPlanEntryError::query()
                ->where('barcode', $this->barCode)
                ->whereNull('new_barcode')
                ->get();

            if ($entryErrors->isEmpty()) {
                return;
            }

            foreach ($entryErrors as $entryError) {
                $errorCommodity = static::query()->where('barCode', $this->barCode)->first();
                if (!$errorCommodity) {
                    continue;
                }

                $entryError->claim_state = ReturnPlanEntryError::CLAIM_STATE_NEW_CLAIM;
                $entryError->save();
            }
        });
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

    public function scopeWithoutDisabled($query)
    {
        return $query->where('state', 'enabled');
    }

    public function scopeBySKU($query, $SKU)
    {
        if (is_array($SKU)) {
            return $query->whereIn('SKU', $SKU)->orWhereIn('barCode', $SKU);
        }
        return $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
    }

    /**
     * @param $warehouseId
     * @wuhuaji_notice 储位 3.0 之后，这里只拿到特定的一个储位
     * 这里的返回值会用在:
     * - 大转小发站内消息： MessageHelper::notifyBulkCommodityToCommon
     */
    public function storageByWarehouse($warehouseId)
    {
        return $this->warehouseStorage()->where('warehouse_id', $warehouseId)->first();
    }

    public function fillWarehouse()
    {
        $warehouses = Warehouse::all();

        foreach ($warehouses as $warehouse) {
            $this->warehouses()->create([
                'warehouse_id' => $warehouse->id,
                'sorting_count' => 0,
                'total_mounted_count' => 0,
            ]);
        }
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

    public function barCodeFromUser()
    {
        return false;
    }

    public function fillBarCode()
    {
        $this->barCode = static::calcBarCode($this->user_id);
        $this->save();
    }

    public static function calcBarCode($user_id)
    {
        $namespace = 'commodity' . $user_id;

        $padLength = Incrementer::padLength(5);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return $user_id . $id;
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

    /**
     * @param $unit
     * @param $prec
     * @return float|int
     * @throws \Exception
     * note: 调用到该函数的地方，传的 unit 都是 m
     */
    public function volume($unit = 'm', $prec = 1)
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

    public function addCount($count, $changeMethod, $warehouseId, $remark = null)
    {
        $manager = new WarehouseManager();
        return $manager->putAway($this->id, $warehouseId, $count, $changeMethod, $remark);
    }

    /**
     * @param $warehouseId
     * @param $area
     * @return int
     * 如果不传 $area，则是获取总库存；否则是获取特定区域的库存
     * note: 因为转运储位上架 不填写 储位表的 commodity_id 字段，所以这里不会统计到转运储位的库存
     */
    public function totalCountByWarehouse($warehouseId, $area = "")
    {
        $sum = 0;
        $query = $this->warehouseStorage()->where('warehouse_id', $warehouseId);
        if (!empty($area)) {
            $query->where('storage_area', $area);
        }

        $res = $query->get();
        foreach ($res as $val) {
            if ($val) {
                $sum += $val->storageCommodity->where('warehouse_id', $warehouseId)->sum('mounted_count');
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

    public function storageContainerId($warehouseId = '')
    {
        $containers = [];
        if (empty($warehouseId)) {
            $warehouses = Warehouse::all();
        } else {
            $warehouses = Warehouse::where('id', $warehouseId)->get();
        }

        foreach ($warehouses as $warehouse) {
            $storage = $this->storageByWarehouse($warehouse->id);
            if ($storage) {
                $containers[] = $storage->container_id;
            }
        }

        return implode(", ", $containers);
    }

    public function shippingCount($warehouseId = null)
    {
        $count = 0;
        $items = InboundOrderBoxItem::where('commodity_id', $this->id)->get();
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
        $warehouse = $this->commodityWarehouse($warehouseId);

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

    public function addSortingCount($count, $warehouseId)
    {
        DB::transaction(function () use ($count, $warehouseId) {
            $warehouse = $this->warehouses()
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();

            if (!$warehouse) {
                throw new LogicException(Helper::trans("exceptions.commodity-not-found-in-warehouse", [
                    'warehouseId' => $warehouseId,
                    'commodityId' => $this->id
                ]));
            }

            $warehouse->sorting_count += $count;
            $warehouse->save();
        });
    }

    public function deduceSortingCount($count, $warehouseId)
    {
        DB::transaction(function () use ($count, $warehouseId) {
            $warehouse = $this->warehouses()
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();

            if (!$warehouse) {
                throw new LogicException(Helper::trans("exceptions.commodity-not-found-in-warehouse", [
                    'warehouseId' => $warehouseId,
                    'commodityId' => $this->id
                ]));
            }

            $warehouse->sorting_count -= $count;
            if ($warehouse->sorting_count < 0) {
                $warehouse->sorting_count = 0;
            }
            $warehouse->save();
        });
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
    public function toBulkCommodity($changeCount, $warehouseId)
    {
        DB::transaction(function () use ($changeCount, $warehouseId) {
            // 1, 先生成一下下架任务，但不生成下架方案，管理员开始操作时，再生成方案
            $task = WarehouseStorageTask::generate(
                $this->id,
                $changeCount,
                $warehouseId,
                $this->id,
                WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
                false
            );

            $task->log()->create([
                'meta' => [
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $this->id,
                ],
            ]);

            //            $this->transferCount = $changeCount;
            //
            //            // 转移库存，扣减一般库存，增加大宗库存
            //            $inventoryManager = $this->getInventoryManager(
            //                InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY
            //            );
            //            $inventoryManager->setBulkCommodity($bulkCommodity);
            //            $inventoryManager->setExternalData(['warehouse_id' => $warehouseId,]);
            //            $inventoryManager->doInventory();
            //
            //            // 保存价目明细
            //            $this->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
            //            $chargeManager = $this->getChargeManager();
            //            $chargeManager->setMeta(['warehouse_id' => $warehouseId,]);
            //            $chargeManager->doCharge(ChargeManager::CHARGE_TERM_MUTIPLE);
        });
    }

    /**
     * 完成小转大任务
     * @param $changeCount
     * @param $warehouseId
     * @param $commonCommodity
     * @param $shelvesData
     */
    public function taskToFinishBulkCommodity($changeCount, $warehouseId, $commonBulkCommodity, $shelvesData, $taskId)
    {
        $now = Carbon::now();
        DB::transaction(function () use (
            $changeCount,
            $warehouseId,
            $commonBulkCommodity,
            $shelvesData,
            $now,
            $taskId
        ) {
            $this->transferCount = $changeCount;

            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $commonBulkCommodity->user_id;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = WarehouseStorage::SOURCE_FROM_COMMODITY;
            $storageBatch->source_id = $commonBulkCommodity->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            // 转移库存，扣减一般库存，增加大宗库存
            $inventoryManager = $this->getInventoryManager(
                InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY
            );
            $inventoryManager->setBulkCommodity($commonBulkCommodity);
            $inventoryManager->setExternalData([
                'warehouse_id' => $warehouseId,
                'shelvesData' => $shelvesData,
                'storageBatch' => $storageBatch,
                'source_id' => $taskId,
                'now' => $now,
            ]);
            $inventoryManager->doInventory();

            // 计费
            $this->currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $warehouseId]);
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
            //InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => new Services\Inventory\Manager\CommodityManager($this),
            //头程
            InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => new Services\Business\Inventory\Manager\WarehouseEntryManager($this),
            //退件
            InventoryLog::CHANGE_METHOD_RETURN_ORDER => new Services\Business\Inventory\Manager\ReturnOrderManager($this),
            //认领
            InventoryLog::CHANGE_METHOD_RETURN_CLAIM => new Services\Business\Inventory\Manager\ReturnOrderClaimManager($this),
            //零星上架
            InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY => new ScatteredShelvesManager($this),
            //异常货物上架
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => new Services\Business\Inventory\Manager\ReturnPlanErrorManager($this),
            //退仓
            InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => new Services\Business\Inventory\Manager\ReturnPlanEntryManager($this),
        ];
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Business\Charge\Manager\CommodityManager(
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
        self::creating(function ($model) {
            if (!$model->barCode) {
                $model->barCode = self::calcBarCode($model->user_id);
                $model->setAttribute('barCode', $model->barCode);
            }
            if (static::query()->where('barCode', $model->barCode)->exists()) {
                throw new LogicException(Helper::trans('commodity.boot.barcode-exists', ['barcode' => $model->barCode]));
            }
            if (static::query()->where('SKU', $model->SKU)->exists()) {
                throw new LogicException(Helper::trans('commodity.boot.sku-exists', ['sku' => $model->SKU]));
            }
        });
        self::created(function ($model) {
            if ($model->warehouses() && $model->warehouses->isEmpty()) {
                $model->fillWarehouse();
            }
            RobotTrait::checkBarcodeIsReserve($model->barCode);
            HybridPickingTrait::checkBarcodeIsReserve($model->barCode);
        });
        self::updating(function ($model) {
            RobotTrait::checkBarcodeIsReserve($model->barCode);
            HybridPickingTrait::checkBarcodeIsReserve($model->barCode);
            self::watchPropertyChange($model);
        });
        self::updated(function ($model) {
            // 顺丰商品信息变更推送-管理端
            if (SfTools::getSfUserId() == $model->user_id) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                SfSkuInfoChangePush::dispatch($model->id, $model->user_id, $model->toArray(), $model->toArray(), Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:sku-info-change')->afterCommit();
            }
        });

        Commodity::observe(UserDisableObserver::class);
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

        $list = [$this->length, $this->width, $this->height];
        rsort($list);

        list($commodityLengh, $commodityWdith, $commodityHeight) = $list;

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
            throw new LogicException(Helper::trans('commodity.validate.dimension-mismatch'));
        }

        $typeIndex = max($lengthIndex, $widthIndex, $heightIndex, $weightIndex);
        return $types[$typeIndex]['short_name'];
    }


    public static function getOutboundAreaStatic($commodityId, $warehouseId)
    {
        $area = CommodityWarehouse::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        return $area ? $area->storage_area : null;
    }

    public static function updateOutboundAreaStatic($commodityId, $warehouseId, $newValue)
    {
        if (!in_array($newValue, [Warehouse::AREA_RACK, Warehouse::AREA_STACK])) {
            return;
        }
        $area = CommodityWarehouse::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->first();
        if (!$area) {
            throw new LogicException(Helper::trans('commodity.update-outbound-area.not-found', [
                'commodityId' => $commodityId,
                'warehouseId' => $warehouseId
            ]));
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
     * @param $commodityId
     * @throws LogicException
     * 用于确保： 上架/出库/补货/商品转移，不会同时触发
     */
    public static function banByConcurrency($commodityId, $warehouseId, $scene = '')
    {
        Helper::writeLog('inventory-lock', 'banByConcurrency |' . $commodityId . '|' . $warehouseId . '|' . $scene);
        $lock = self::banByCommodityId($commodityId, $scene);
        self::banByTransfer($commodityId, $warehouseId);
        return $lock;
    }

    /**
     * @param $commodityId
     * @throws LogicException
     * 确保当前没有其他操作库存的任务
     * 暂时设置一个 20s 的锁
     * 如果当前有其他任务在操作库存，则抛出异常
     */
    public static function banByCommodityId($commodityId, $scene = '')
    {
        $key = $commodityId . '-TRANSFER';
        $lock = Cache::lock($key, 20);
        Helper::writeLog('inventory-lock', 'banByCommodityId |' . $key . '|' . $scene);

        try {
            // 如果当前无法获得锁，则最多等待21秒，这样尽可能避免无法获得锁而抛出异常
            // 之所以等待21秒，而不是20秒，因为 block 的重试间隔为250毫秒；如果刚好设置为20秒，则可能刚好赶上重试间隔，导致无法获得锁
            $lock->block(21);
        } catch (\Exception $e) {
            $commodity = self::find($commodityId);
            $barcode = $commodity ? $commodity->barCode : $commodityId;
            Helper::writeLog('inventory-lock', 'could not get lock |' . $commodityId . '|' . $key);
            throw new LogicException(Helper::trans('commodity.lock.commodity-in-use', ['barcode' => $barcode]));
        }
        return $lock;
    }

    public static function releaseLock($lock, $commodityId, $scene)
    {
        Helper::writeLog('inventory-lock', 'releaseLock |' . $commodityId . '|' . $scene);
        $lock->forceRelease();
    }

    /**
     * 如果商品正在转移中，不能发起触发库存变更的操作
     */
    public static function banByTransfer($commodityId, $warehouseId)
    {
        $exist = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $warehouseId,
        ])->whereIn('source_type', [WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER])
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->exists();
        if ($exist) {
            $commodity = self::find($commodityId);
            $barcode = $commodity ? $commodity->barCode : $commodityId;
            throw new TransferException(Helper::trans("exceptions.commodity.transfer-pending", ['barcode' => $barcode]));
        }
    }

    /**
     * 返回 [可用库存,实际库存,锁定库存]
     * @param $warehouseId
     * @return array
     */
    public function getAvailableCount($warehouseId): array
    {
        $total = $this->totalCountByWarehouse($warehouseId);

        $lockCount = 0;
        $lockCount += $this->sortingCountByWarehouse($warehouseId);

        // 订单锁定数量 + 统计非订单、非补货的锁定数量
        $containers = $this->warehouseStorage()->where('warehouse_id', $warehouseId)->get();
        foreach ($containers as $container) {
            $lockCount += $container->backlogs()
                ->where('commodity_id', $this->id)
                ->whereNotIn('source', [ // 需要排除掉 补货 的方案，因为补货最终补货不会扣减库存
                    WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageCommodityBacklog::SOURCE_ORDER,
                    //大宗source平移过来
                    WarehouseStorageTask::SOURCE_BULK_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_ROBOT_RACK_COMMODITIES_TRANSFER,
                    WarehouseStorageTask::SOURCE_BULK_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
                ])
                ->sum('count');
        }

        $availableCount = max($total - $lockCount, 0);
        return [$availableCount, $total, $lockCount];
    }

    /**
     * 判断一个商品能否下架对应库存数
     * 总锁定数量 = 订单的 sorting_count + 非订单、非补货的锁定数量（例如：零星下架、大小转换）
     * @return bool
     */
    public function canDeduceCount($count, $warehouseId, $throw = true)
    {
        list($availableCount, $total, $lockCount) = $this->getAvailableCount($warehouseId);
        if ($count > $availableCount) {
            $message = "商品 {$this->barCode} 总库存为：$total, 锁定库存为 $lockCount, 需要下架: $count, 无法下架";
            Helper::writeLog('backlog', $message);
            Helper::writeLog('inventory', $message); // 保存一份到 inventory 中，方便查看
            if ($throw) {
                throw new LogicException(Helper::trans('commodity.deduce.insufficient-stock', [
                    'barcode' => $this->barCode,
                    'count' => $availableCount
                ]));
            }
            return false;
        }

        return true;
    }

    /**
     * 获取换标费（小转大）折扣
     */
    public function getChangeBarcodeDiscount($warehouseId)
    {
        return $this->user->getDiscount(
            $warehouseId,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_CHANGE_BARCODE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    /**
     * 校验是否是当前仓库首次上架
     */
    public function isFirstEntry($warehouseId)
    {
        // need_measure 为 true 的商品为全仓库首次上架
        if ($this->need_measure) {
            return true;
        }
        // 优先查询是否有清点数据，有表示已有上架
        $stockTakeCount = InboundOrderStocktakeItem::query()->where([
            'commodity_id' => $this->id,
            'warehouse_id' => $warehouseId,
        ])->count();
        if ($stockTakeCount > 0) {
            return false;
        }
        // 如果没有清点数据（储位2.0，3.0前的历史数据），查询是否有头程箱，且头程是否已经上架
        $itemTableName = (new InboundOrderBoxItem())->getTable();
        $boxTableName = (new InboundOrderBox())->getTable();
        $entryTableName = (new InboundOrder())->getTable();
        $entryBoxItemCount = DB::table($itemTableName)
            ->join($boxTableName, $itemTableName . '.box_id', '=', $boxTableName . '.id')
            ->join($entryTableName, $boxTableName . '.entry_id', '=', $entryTableName . '.id')
            ->where($itemTableName . '.commodity_id', $this->id)
            ->where($entryTableName . '.warehouse_id', $warehouseId)
            ->where($entryTableName . '.state', InboundOrder::STATE_ON_SHELVES)
            ->where($entryTableName . '.is_transport', false)
            ->whereNull($itemTableName . '.deleted_at')
            ->where(function ($query) use ($itemTableName) {
                // 头程箱子清点数量是否等于上架数量
                $query->orWhereRaw("{$itemTableName}.count = {$itemTableName}.mounted_count")
                    ->orWhereRaw("{$itemTableName}.count = {$itemTableName}.real_count");
            })
            ->count();
        if ($entryBoxItemCount > 0) {
            return false;
        }
        return true;
    }

    /**
     * 更新产品的尺寸重量，比较传入的值和原始值，取大的保留
     */
    public function updateSizeAndWeight($length, $width, $height, $weight, string $source = self::SOURCE_MANUAL)
    {
        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);
        if ($this->need_measure || $source == self::SOURCE_DEVICE) {
            // 全仓库首次上架，以传入的值为准  https://github.com/zipto/backend-app/issues/3271
            // 或者，几何设备测量的结果，以设备测量结果为准 self::SOURCE_DEVICE 为几何设备标识 - https://github.com/zipto/backend-app/issues/5198
            list($updateLength, $updateWidth, $updateHeight) = $lengthArr;
            $updateWeight = $weight;
        } else {
            // 非全仓库首次上架，其他仓库已测量过，以最大值为准
            $updateLength = max($this->length, $lengthArr[0]);
            $updateWidth = max($this->width, $lengthArr[1]);
            $updateHeight = max($this->height, $lengthArr[2]);
            $updateWeight = max($this->weight, $weight);
        }
        $this->length = $updateLength;
        $this->width = $updateWidth;
        $this->height = $updateHeight;
        $this->weight = $updateWeight;
        if ($this->isDirty()) {
            // 数据变更，记录日志
            // @codingStandardsIgnoreStart
            Helper::writeLog(
                'update_size_and_weight',
                `商品ID:{$this->id},BarCode:{$this->barCode},` . $this->need_measure ? '全仓库' : '非全仓库' . '首次上架;' . PHP_EOL .
                    `原尺寸:{$this->length}x{$this->width}x{$this->height},重量:{$this->weight};` . PHP_EOL .
                    `新尺寸：{$updateLength}x{$updateWidth}x{$updateHeight},重量:{$updateWeight}`
            );
            // @codingStandardsIgnoreEnd
            // 尺寸重量修正以后，将是否需要测量设置为 false
            $this->need_measure = false;
            $this->save();
        }
    }

    // 增加库存
    public function addWarehouseMountedCount($count, $warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId, true);

        $beforeCount = $warehouse->total_mounted_count ?? 0;
        $newCount = $beforeCount + $count;

        $warehouse->total_mounted_count = $newCount;
        if (!$warehouse->save()) {
            throw new InventoryException(Helper::trans('commodity.add-warehouse-mounted-count.save-failed'));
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
            throw new InventoryException(Helper::trans('commodity.deduce-warehouse-mounted-count.save-failed'));
        }

        return [$beforeCount, $newCount];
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
            throw new InventoryException(Helper::trans("exceptions.commodity-not-found-in-warehouse", [
                'warehouseId' => $warehouseId,
                'commodityId' => $this->id
            ]));
        }
        return $warehouse;
    }

    /**
     * 从 (bulk_)commodity_warehouses 表取出来的库存总数
     * 注意：如果要做增删改使用，应该从储位中实时统计
     */
    public function warehouseMountedCount($warehouseId)
    {
        $warehouse = $this->commodityWarehouse($warehouseId);
        return $warehouse->total_mounted_count ?? 0;
    }


    /**
     * 从占据储位的storageCommodity实时累加出来的库存总数
     */
    public function warehouseMountedCountRealTime($warehouseId)
    {
        return WarehouseStorageBoxCommodity::query()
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
     * 产品出现过的仓库
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function handleWarehouses()
    {
        return $this->hasMany(
            WarehouseCommodity::class,
            'commodity_id',
        );
    }

    public function sfCommodity(): HasOne
    {
        return $this->hasOne(SfCommodity::class, 'commodity_id', 'id');
    }

    /**
     * 获取商品当前条码
     * @param string $barcode
     * @return mixed
     */
    public static function getCommodityCurrentBarcode(string $barcode)
    {
        $currentBarcode = $barcode;

        // 如果条码为空，直接返回
        if (empty($barcode)) {
            return $currentBarcode;
        }

        $commodity = Commodity::query()
            ->where(function (Builder $query) use ($barcode) {
                $query->where('barCode', $barcode)
                    ->orWhereRaw('? = ANY(string_to_array("platformBarCodes", \',\'))', [$barcode]);
            })
            ->get();
        if ($commodity->count() > 1) {
            $error = "出现新旧条码冲突，匹配条码 {$barcode} 的产品存在多个，分别为：" . PHP_EOL;
            foreach ($commodity as $item) {
                $error .= "产品名称: {$item->declareChineseName}, 条码: {$item->barCode}, 旧条码: {$item->platformBarCodes}; " . PHP_EOL;
            }
            $request = request();
            $user = $request->user();
            // @codingStandardsIgnoreStart
            NotifyServer::sendInfo(
                "请求用户：" . (is_null($user) ? "Console" : "{$user->id}({$user->name})") . PHP_EOL .
                    "请求地址：{$request->url()};" . PHP_EOL .
                    $error,
                [Feishu::TAG_SYSTEM],
                Feishu::LEVEL_ERROR
            );
            // @codingStandardsIgnoreEnd
            throw new LogicException($error);
        }

        if ($commodity->isNotEmpty()) {
            $currentBarcode = $commodity->first()->barCode;
        }

        return $currentBarcode;
    }
}
