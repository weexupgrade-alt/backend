<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\GenerateWarehouseEntryPdf;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\Temu\TemuQueryEntries;
use App\Observers\UserDisableObserver;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Global\Warehouse\FeatureControlService;
use App\Services\Business\Inventory\AssignWarehouse;
use App\Services\Business\Inventory\Manager\WarehouseEntryManager;
use App\Services\Business\Notify\SfNotify;
use App\Services\Global\SequinModelGlobalCaching\AggregationRelationCacheObserver;
use App\Services\Global\SequinModelGlobalCaching\ShippingCountsGlobalCacheTrait;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HasStateTable;
use App\Traits\StateMachine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use OwenIt\Auditing\Contracts\Auditable;
use Throwable;

/**
 * App\InboundOrder
 *
 * @property int $item_count
 * @property int $item_real_count
 * @property int $item_mounted_count
 * @property string $created_at
 * @property User $user
 * @property Collection|null $items
 * @property Warehouse $warehouse
 * @property Carbon $created_at
 * @property string $put_on_at
 * @property \Illuminate\Database\Eloquent\Collection|\App\InboundOrder|\App\InboundOrderBox[] $boxes
 * @method static InboundOrder orderIdPrefix()
 * @property int $id
 * @property string $entryId
 * @property string|null $trackingNumber
 * @property bool $selfDelivery
 * @property string $weight
 * @property string|null $delivery
 * @property string|null $state
 * @property string|null $sender
 * @property string|null $address
 * @property string|null $zipCode
 * @property string|null $contact
 * @property string|null $remark
 * @property string|null $questionRemark
 * @property int $user_id
 * @property-read int|null $boxes_count
 * @property int $warehouse_id
 * @property string|null $commercial_invoice_url
 * @property string|null $packing_list_url
 * @property string|null $customs_file_url
 * @property string|null $entry_type
 * @property bool $is_official_shipper
 * @property bool $has_live_unloading_charge
 * @property string|null $container_standard
 * @property string $currency
 * @property bool $is_truck
 * @property bool $is_transport
 * @property int $count_status
 * @property array|null $state_table
 * @property int $arrived_truck_count
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $load_type 整柜装载类型
 * @property-read Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $show_state
 * @property-read mixed $total_items_count
 * @property-read mixed $total_items_mounted_count
 * @property-read mixed $total_items_put_count
 * @property-read mixed $total_items_real_count
 * @property-read int|null $items_count
 * @property-read Collection|\App\OutboundOrder[] $orders
 * @property-read int|null $orders_count
 * @property-read \App\InboundOrderReservation|null $reservation
 * @property-read Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read Collection|\App\InboundOrderStocktake[] $stockTake
 * @property-read int|null $stock_take_count
 * @property-read TemuQueryEntries|null $temuEntry
 * @property string $import_status 订单导入状态 导入状态：importing(导入中)、imported(导入结束)
 * @property string|null $import_start_time 订单导入开始时间
 * @property string|null $import_end_time 订单导入结束时间
 * @property SfInboundOrder $sfInboundOrder
 * @property string $entryId_dns1d
 * @property array|null $pdf_url
 */
class InboundOrder extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use SoftDeletes;
    use AssignWarehouse;
    use HasSnowflakePrimary;
    use HasStateTable;
    use CurrencyStorage;

    //引入全局中心缓存
    use ShippingCountsGlobalCacheTrait;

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

    // 货柜装载类型：卸货所需时间和劳动力的不同
    public const LOAD_TYPE_FLOOR = 'floor';    // 落地柜 / 地板散装 - 货物直接塞满货柜
    public const LOAD_TYPE_PALLET = 'pallet';   // 打板柜 / 托盘整装 - 货物预先打好装在托盘上，再把托盘装进货柜
    public string $order_type = InboundOrder::class;

    protected $chargeManager = null;
    protected $chargeType = null;

    private $backendTaskMark = null;
    private $backendTaskMarkLoaded = null;
    // 导入中 Ids 的 redis KEY
    public const IMPORT_ING_ID_LIST_REDIS_KEY = Helper::REDIS_KEY_PREFIX . "import:inboundIds";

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
        'load_type', // 整柜装载类型
        'import_status', // 订单导入状态 导入状态：importing(导入中)、imported(导入结束)
        'import_start_time', // 订单导入开始时间
        'import_end_time',// 订单导入结束时间
        'pdf_url', // 打印生成的 PDF 链接
    ];

    protected $appends = [
        'total_items_count',
        'total_items_mounted_count',
        'total_items_real_count',
        'total_items_put_count', // 以上架商品数量
        'show_state',
        'actions',
    ];

    public $arrivedTruckCount; // 卡车实到卡板数量

    //protected $table = 'v2_warehouse_entries';

    protected $casts = [
        'state_table' => 'array',
        'created_at' => 'datetime',
        'pdf_url' => 'array',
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
                'label' => Helper::trans('inbound-order.get-filters.tracking-number'),
                'name' => 'trackingNumber',
            ],
            self::filterDate(),
            [
                'type' => 'select',
                'name' => 'state',
                'label' => Helper::trans('inbound-order.get-filters.state'),
                'options' => 'enums.warehouse-entries-plan.state',
            ],
            [
                'type' => 'select',
                'name' => 'entryType',
                'label' => Helper::trans('inbound-order.get-filters.entry-type'),
                'options' => 'enums.warehouse-entries-plan.entryType',
            ],
            [
                'type' => 'select',
                'name' => 'isOfficialShipper',
                'label' => Helper::trans('inbound-order.get-filters.is-official-shipper'),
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
                    $this->updateBoxState();
                    // 确认后异步生成仓单 PDF（file-service），成功则写入 pdf_url
                    GenerateWarehouseEntryPdf::dispatch($this->id)->onQueue('backend-task');
                },
            ],
            [
                'name' => 'confirm_shipping',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_SHIPPING,
                'after' => function () {
                    $this->updateBoxState();
                    // 草稿直发在途确认后同样异步生成 PDF
                    GenerateWarehouseEntryPdf::dispatch($this->id)->onQueue('backend-task');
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

    /**
     * 计算当前头程单已经预处理箱子内的产品数量
     * @return integer
     */
    public function calGetReceivedCount()
    {
        /** @psalm-suppress UndefinedMagicMethod */
        return $this->boxes->whereIn('state', [
            InboundOrderBox::STATE_RECEIVED,
            InboundOrderBox::STATE_STOCKTAKE,
            InboundOrderBox::STATE_CHECKED,
        ])->sum(function ($box) {
            return $box->items->sum('count');
        });
    }

    /**
     * 订单确认之后，修改订单箱子状态
     * @return void
     * @throws LogicException
     */
    public function updateBoxState(): void
    {
        /** @psalm-suppress UndefinedMagicMethod */
        $this->boxes->each(function (InboundOrderBox $box) {
            $box->runEvent('confirm');
        });
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // ASN编码, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getActionsAttribute()
    {
        // view 查看
        // export 导出
        // print 打印
        // edit-transport 编辑(转运)
        // reserve 预约
        // cancel-reserved 取消预约
        // accept 审核通过
        // reject 拒绝通过审核
        // delete 删除
        // confirm 确认订单
        // edit 编辑(头程单)

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getAdminActions()
    {
        $actions = ['view', 'export', 'print'];

        if (!empty($this->deleted_at)) {
            // 已删除的情况下，跳过后续逻辑
            return $actions;
        }

        if ($this->is_official_shipper && $this->state == static::STATE_CONFIRMED) {
            $actions = array_merge($actions, ['accept', 'reject']);
        }

        if ($this->state == static::STATE_RESERVED) {
            $actions = array_merge($actions, ['cancel-reserved']);
        }

        if ($this->state == static::STATE_DRAFT || $this->state == static::STATE_CONFIRMED) {
            $actions = array_merge($actions, ['edit-transport']);
        }

        if ($this->entry_type != static::TYPE_EXPRESS && $this->state == static::STATE_SHIPPING) {
            $actions = array_merge($actions, ['reserve']);
        }

        if (in_array($this->state, $this->adminCanDeleteStates()) && !$this->isPlatformOrder()) {
            $actions = array_merge($actions, ['delete']);
        }

        return $actions;
    }

    public function getUserActions()
    {
        $actions = ['view', 'export', 'print'];

        if (!empty($this->deleted_at)) {
            // 已删除的情况下，跳过后续逻辑
            return $actions;
        }

        if ($this->state == static::STATE_DRAFT) {
            $actions = array_merge($actions, ['confirm']);
            if (!$this->isPlatformOrder()) {
                $actions = array_merge($actions, ['delete', 'edit']);
            }
        }

        if ($this->state == static::STATE_SHIPPING) {
            if (!$this->isPlatformOrder()) {
                $actions = array_merge($actions, ['edit']);// 运输中也存在允许修改数量 这里禁止
            }
        }

        if ($this->state == static::STATE_CONFIRMED) {
            $actions = array_merge($actions, ['edit']);
        }
        return $actions;
    }


    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     * 关联清点表
     */
    public function stockTake()
    {
        return $this->hasMany(InboundOrderStocktake::class, 'source_id', 'id')
            ->whereIn('source', [
                //小包原有类型
                InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                //大宗原有类型
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
                InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            ]);
    }

    /**
     * @desc 获取商业发票地址 返回oss绝对路径
     * @param $commercialInvoiceUrl
     * @return string|null
     */
    public function getCommercialInvoiceUrlAttribute($commercialInvoiceUrl): ?string
    {
        return Helper::ossUrl($commercialInvoiceUrl);
    }

    /**
     * @desc 保存商业发票地址时候自动转换为oss相对路径
     * @param $commercialInvoiceUrl
     * @return void
     */
    public function setCommercialInvoiceUrlAttribute($commercialInvoiceUrl): void
    {
        $this->attributes['commercial_invoice_url'] = Helper::ossPath($commercialInvoiceUrl);
    }

    /**
     * @desc 获取装箱单地址 返回oss绝对路径
     * @param $packingListUrl
     * @return string|null
     */
    public function getPackingListUrlAttribute($packingListUrl): ?string
    {
        return Helper::ossUrl($packingListUrl);
    }

    /**
     * @desc 保存装箱单地址时候自动转换为oss相对路径
     * @param $packingListUrl
     * @return void
     */
    public function setPackingListUrlAttribute($packingListUrl): void
    {
        $this->attributes['packing_list_url'] = Helper::ossPath($packingListUrl);
    }

    /**
     * @desc 获取报关文件地址 返回oss绝对路径
     * @param $customsFileUrl
     * @return string|null
     */
    public function getCustomsFileUrlAttribute($customsFileUrl): ?string
    {
        return Helper::ossUrl($customsFileUrl);
    }

    /**
     * @desc 保存报关文件地址时候自动转换为oss相对路径
     * @param $customsFileUrl
     * @return void
     */
    public function setCustomsFileUrlAttribute($customsFileUrl): void
    {
        $this->attributes['customs_file_url'] = Helper::ossPath($customsFileUrl);
    }


    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function boxes()
    {
        return $this->hasMany(InboundOrderBox::class, 'entry_id');
    }

    /**
     * @return HasManyThrough
     */
    public function items()
    {
        return $this->hasManyThrough(InboundOrderBoxItem::class, InboundOrderBox::class, 'entry_id', 'box_id');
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
        return $this->morphOne(InboundOrderReservation::class, 'reservable');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphOne
     */
    public function temuEntry()
    {
        return $this->morphOne(TemuQueryEntries::class, 'entryable');
    }

    public function sfInboundOrder(): HasOne
    {
        return $this->hasOne(SfInboundOrder::class, 'inbound_order_id');
    }

    public function scopeShipping($query)
    {
        return $query->whereIn('state', static::userShippingState());
    }

    /**
     * @param $query
     * @return mixed
     * 排除导入中的数据
     */
    public function scopeExcludeImporting($query)
    {
        // 先查询 Redis 列表
        $importingIds = Redis::lrange(self::IMPORT_ING_ID_LIST_REDIS_KEY, 0, -1);
        $importingIds = array_map('intval', $importingIds);

        if (!empty($importingIds)) {
            // Redis 有缓存，优先排除这些 ID
            return $query->whereNotIn('id', $importingIds);
        }

        // Redis 没有缓存，则根据数据库状态排除，防止缓存失效
        return $query->where('import_status', '!=', ExcelReader::$importStatusIng);
    }


    public function getBoxInstances()
    {
        return new InboundOrderBox();
    }

    public function getBoxItemInstances()
    {
        return new InboundOrderBoxItem();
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
        $info = WarehouseStorageBoxCommodity::query()->where("source", "warehouse-entry")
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

        $batch = WarehouseStorageBoxCommodity::whereIn('source_id', $entries_ids)->where('source', 'warehouse-entry')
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
                return in_array($row->status, InboundOrderStocktake::getStockingStatus());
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
            InboundOrder::STATE_CONFIRMED,
            InboundOrder::STATE_SHIPPING,
            InboundOrder::STATE_RESERVED,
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
        $namespace = 'inboundorder' . $user_id . $today;
        $orderId = Incrementer::nextVal($namespace);
        $padLength = Incrementer::padLength(4);
        $orderId = str_pad($orderId, $padLength, '0', STR_PAD_LEFT);
        return static::orderIdPrefix() . $user_id . $today . $orderId;
    }

    /**
     * 校验填写的头程单号是否有效
     */
    public static function isValidEntryId($entryId)
    {
        return preg_match("/^B?A\d{15,16}$/", $entryId);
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
            throw new LogicException(Helper::trans('inbound-order.before-finished.cant-finish'));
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
            throw new LogicException(Helper::trans('inbound-order.validate-order-items.unknown-products'));
        }
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table ?? [], [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    /**
     * 实际通过 ChargeManager 计费逻辑
     */
    public function chargePrice()
    {
        $this->setChargeType(static::CHARGE_UNLOADING);
        $this->save();
        $manager = $this->getChargeManager();
        $manager->setMeta(['warehouse_id' => $this->warehouse_id]);
        $manager->doCharge();
    }

    // IChargeable implements
    public function runCharge($params)
    {
        $res = [];
        $now = Carbon::now();
        list($shelvesData, $stockTakeId, $isTransport) = $params;

        DB::transaction(function () use (&$res, $shelvesData, $stockTakeId, $now, $isTransport) {
            // 获取清点详情
            $stockTake = InboundOrderStocktake::query()->findOrFail($stockTakeId);

            // 走到这一步接下来就是要上架了，将本次上架数量 回写到 $entry 的 item_real_count 属性内
            // 如果是转运，那么则从箱子内拿取上架的商品数量
            if ($isTransport) {
                $stockTakeBoxes = $stockTake->boxes;
                $boxItems = InboundOrderBoxItem::query()->select(['id', 'count', 'commodity_id', 'box_id'])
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
            $storageBatch = new PutawayWarehouseStorageBatch();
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
                        throw new LogicException(Helper::trans('inbound-order.run-charge.commodity-not-exist', [
                            'commodityId' => $data['commodity_id']
                        ]));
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
                $manager->setMeta($this->entryId);
                $manager->setStorageArea($data['storage_area']); // 设置区域
                $manager->setMaxcount($data['maxcount'] ?? null);  // 最大发货数量
                $manager->setContainerId($data['container_id']);  // 储位编号
                $manager->doInventory();

                $res[$commodity->id] = $manager->result;
            }

            $this->saveStateTable();
            // 入库单可重复上架，只有第一次上架需要执行finished
            // SF 订单在关单时扣费
            if ($this->canRunEvent('finished')) {
                // 入库单可重复上架，只有第一次上架需要执行扣费
                if (!$this->isSfOrder()) {
                    $this->chargePrice();
                }
                $this->runEvent('finished');
            }
        });
        // 顺丰-上架推送-需要回推顺丰
        if ($this->isSfOrder()) {
            try {
                $this->sfInboundOrder->putAwayChange($stockTakeId);
            } catch (Throwable $e) {
                // @codingStandardsIgnoreLine
                SfNotify::putAwayError($this->entryId, $e);
            }
        }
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
            throw new LogicException(Helper::trans('inbound-order.set-charge-type.unsupported-type'));
        }

        if ($type == static::CHARGE_UNLOADING) {
            $official = $this->is_official_shipper ? static::TYPE_SHIPPER_OFFICIAL : static::TYPE_SHIPPER_THIRDPARTY;
            $entryType = $this->entry_type;

            if (!static::supportEntryType($this->is_official_shipper, $this->entry_type)) {
                throw new LogicException(Helper::trans('inbound-order.set-charge-type.unsupported-type'));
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
            static::CHARGE_UNLOADING_OFFICIAL_FULL => new Services\Business\Charge\Manager\WarehouseEntry\Official\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_OFFICIAL_PARTLY => new Services\Business\Charge\Manager\WarehouseEntry\Official\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_FULL => new Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_PARTLY => new Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_EXPRESS => new Services\Business\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingExpressManager($this),
        ];
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function performWarehouseCommodityAndUserRelation()
    {
        WarehouseUser::createWarehouseUserRelation($this->warehouse_id, $this->user_id);

        foreach ($this->items()->get() as $item) {
            WarehouseCommodity::createWarehouseCommodityRelation($this->warehouse_id, $item->commodity_id);
        }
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

    /**
     * 观察者事件回调方法返回此模型里的全局中心生成的缓存KEY
     * @param $model
     * @return array
     */
    public function observerSequinGlobalCacheKeys($model): array
    {
        $items = $model->items;
        $warehouseId = $model->warehouse_id;
        $userId = $model->user_id;
        $return = [];
        $items->map(function ($item) use (&$return, $warehouseId, $userId) {
            $commodityId = $item->commodity_id;
            $itemReturn = self::shippingCountWarehouseSequinGlobalCacheKeys([
                [
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodityId
                ],
                [
                    'warehouse_id' => $warehouseId,
                    'user_id' => $userId,
                    'commodity_id' => $commodityId
                ]
            ]);
            $return = array_merge($return, $itemReturn);
        });
        return $return;
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::currencyBoot();

        self::creating(function ($model) {
            $warehouseId = $model->warehouse_id ?: Commodity::currentWarehouse();

            $model->entryId = self::calcEntryId($model->user_id);
            $model->state = self::initState();

            // 检查仓库是否支持创建入库单
            FeatureControlService::checkWarehouseFeature($warehouseId, FeatureControlService::FEATURE_INBOUND_CREATE);
        });

        self::updating(function ($model) {
            // 如果订单仓库发生变化 则需要检查新仓库是否支持创建入库单
            if ($model->isDirty('warehouse_id')) {
                $warehouseId = $model->warehouse_id ?: Commodity::currentWarehouse();
                FeatureControlService::checkWarehouseFeature($warehouseId, FeatureControlService::FEATURE_INBOUND_CREATE);
            }
            // 如果订单状态发生变化，更新 pdf_url、state、updated_at 字段，则将 pdf_url 置空，需重新生成 PDF
            // 退仓计划等继承模型可能没有 pdf_url 字段
            if (get_class($model) === self::class) {
                $dirtyKeys = array_keys($model->getDirty());
                $noOtherBusinessChange = empty(array_diff($dirtyKeys, ['pdf_url', 'state', 'updated_at']));
                // 如果是单纯的回写 pdf_url，不要置空
                if (!$noOtherBusinessChange && !in_array('pdf_url', $dirtyKeys, true)) {
                    $model->pdf_url = null;
                }
            }
        });

        self::created(function ($model) {
            $entryId = $model->entryId;
            if (0 === strpos($entryId, 'RP')) {
                //退仓计划不处理
            } else {
                // 创建完头程之后给管理员发消息
                MessageHelper::notifyEntryCreated($model);
            }
            $model->performWarehouseCommodityAndUserRelation();
        });

        self::updated(function ($model) {
            $model->performWarehouseCommodityAndUserRelation();
        });

        self::observe(UserDisableObserver::class);

        //注册 观察者事件全局中心缓存清理
        self::observe(AggregationRelationCacheObserver::class);
    }

    /**
     * 判断是否是 顺丰订单
     */
    public function isSfOrder(): bool
    {
        return $this->sfInboundOrder !== null;
    }

    /**
     * 判断是否是 第三方合作平台订单
     */
    public function isPlatformOrder(): bool
    {
        return $this->isSfOrder();
    }
}
