<?php

namespace App;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\Observers\UserDisableObserver;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Global\Warehouse\FeatureControlService;
use App\Services\Business\Inventory\AssignWarehouse;
use App\Traits\HasPriceTable;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntry
 *
 * @property Warehouse $warehouse
 * @property int $id
 * @property string $entryId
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
 * @property int|null $boxes_count
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $is_truck
 * @property string|null $cant_sold_barcodes
 * @property string|null $ws_storage_index
 * @property bool $is_check_repair
 * @property array|null $price_table
 * @property bool $is_inbound_first
 * @property int $warehouse_id
 * @property string|null $scan_order_at
 * @property string $currency 多币种参数
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBox[] $boxes
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $addtion_price_table
 * @property string|null $commercial_invoice_url
 * @property string|null $customs_file_url
 * @property string|null $packing_list_url
 * @property-read mixed $show_state
 * @property-read mixed $state_table
 * @property-read mixed $total_items_count
 * @property-read mixed $total_items_mounted_count
 * @property-read mixed $total_items_put_count
 * @property-read mixed $total_items_real_count
 * @property-read mixed $tracking_urls
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ReturnPlanEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\InboundOrderStocktake[] $stockTake
 * @property-read int|null $stock_take_count
 * @property-read \App\Models\Temu\TemuQueryEntries|null $temuEntry
 * @property-read \App\User $user
 * @property-read \App\InboundOrderReservation $reservation
 * @property string $import_status 订单导入状态 导入状态：importing(导入中)、imported(导入结束)
 * @property string|null $import_start_time 订单导入开始时间
 * @property string|null $import_end_time 订单导入结束时间
 */
class ReturnPlanEntry extends InboundOrder implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use StateMachine;
    use HasPriceTable;
    use SoftDeletes;
    use AssignWarehouse;

    public const STATE_DRAFT = 'draft';
    public const STATE_CONFIRMED = 'confirmed';
    public const STATE_CHECKING = 'checking';
    public const STATE_CHECKED = 'checked';

    public const SHOW_STATE_DELETED = 'deleted';

    public const IMPORT_ING_ID_LIST_REDIS_KEY = Helper::REDIS_KEY_PREFIX . "import:ReturnPlanIds";


    protected $casts = [
        'price_table' => 'array',
    ];

    protected $fillable = [
        'delivery',
        'selfDelivery',
        'remark',
        'sender',
        'address',
        'zipCode',
        'contact',
        'price_table',
        'boxes_count',
        'user_id',
        'is_truck',
        'is_check_repair',
        'is_inbound_first',
        'cant_sold_barcodes',
        'warehouse_id',
        'scan_order_at',
        'state',
        'import_status', // 订单导入状态 导入状态：importing(导入中)、imported(导入结束)
        'import_start_time', // 订单导入开始时间
        'import_end_time',// 订单导入结束时间
    ];

    protected $appends = [
        'tracking_urls',
        'total_items_count',
        'total_items_real_count',
        'show_state',
        'actions',
    ];

    //由于父类里指定了$table，所以子类需要重写$table
    protected $table = 'return_plan_entries';

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'queryUserId',
            ],
            [
                'type' => 'tag',
                'label' => Helper::trans('return-plan-entry.get-filters.order-id-or-tracking'),
                'name' => 'multiOrderIdOrTrackingNo',
                'validations' => [
                    'isAlphanumericDashSpace' => true
                ]
            ],
            self::filterDate(),
            [
                'type' => 'select',
                'label' => 'state',
                'name' => 'queryState',
                'options' => 'enums.return-plan-entries.state',
            ],
        ];
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
            static::STATE_CONFIRMED, //已确认
            static::STATE_CHECKING, // 清点中
            static::STATE_CHECKED, //订单完成
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMED,
                'before' => function () {
                },
                'after' => function () {
                    $this->performWarehouseCommodityAndUserRelation();
                    MessageHelper::notifyReturnEntryCreated($this);
                },
            ],
            [
                'name' => 'checking',
                'from' => static::STATE_CONFIRMED,
                'to' => static::STATE_CHECKING,
            ],
            [
                'name' => 'confirm_revert',
                'from' => static::STATE_CHECKED,
                'to' => static::STATE_CONFIRMED,
            ],
            [
                'name' => 'checking_revert',
                'from' => static::STATE_CHECKED,
                'to' => static::STATE_CHECKING,
            ],
            [
                'name' => 'finish',
                'from' => [
                    static::STATE_DRAFT,
                    static::STATE_CONFIRMED,
                    static::STATE_CHECKING,
                ],
                'to' => static::STATE_CHECKED,
                'after' => function () {
                    $this->finished();
                },
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getActionsAttribute()
    {
        // view 查看
        // confirm 确认退仓计划
        // delete 删除
        // print 打印

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getAdminActions()
    {
        $actions = ['print'];
        if (empty($this->deleted_at)) {
            $actions = array_merge($actions, ['delete']);
        }
        return $actions;
    }

    public function getUserActions()
    {
        $actions = [];

        if (!empty($this->deleted_at)) {
            return $actions;
        }

        $actions[] = 'view';

        if ($this->isState(static::STATE_DRAFT)) {
            $actions = array_merge($actions, ['confirm', 'delete']);
        }

        if ($this->isState(static::STATE_CONFIRMED)) {
            $actions = array_merge($actions, ['delete']);
        }

        return $actions;
    }

    public function boxes()
    {
        return $this->hasMany(ReturnPlanEntryBox::class, 'entry_id');
    }

    public function items()
    {
        return $this->hasManyThrough(ReturnPlanEntryBoxItem::class, ReturnPlanEntryBox::class, 'entry_id', 'box_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    protected static function orderIdPrefix()
    {
        return 'RP';
    }

    protected static function commodityQuery()
    {
        return Commodity::query();
    }

    public static function initState()
    {
        return 'draft';
    }

    /**
     * 对前端返回可展示的状态
     */
    public function getShowStateAttribute()
    {
        $showState = $this->state;
        if (!empty($this->deleted_at)) {
            return self::SHOW_STATE_DELETED;
        }
        return $showState;
    }

    public function getScanOrderAtAttribute()
    {
        return $this->attributes['scan_order_at'];
    }

    public function getTrackingUrlsAttribute()
    {
        return $this->trackings();
    }

    public function humanState()
    {
        switch ($this->state) {
            case static::STATE_DRAFT:
                return __('states.draft');
            case static::STATE_CONFIRMED:
                return __('states.confirmed');
            case static::STATE_CHECKING:
                return __('states.checking');
            case static::STATE_CHECKED:
                return __('states.checked');
        }

        return '-';
    }

    public function canCheck()
    {
        return in_array($this->state, [
            static::STATE_CHECKING,
            static::STATE_CONFIRMED,
        ]);
    }

    public function finished()
    {
        $this->scan_order_at = \Carbon\Carbon::now();
        $this->save();
    }

    public function isAllChecked()
    {
        return $this->boxes->every(function ($item, $key) {
            return $item->state == ReturnPlanEntryBox::STATE_CHECKED;
        });
    }

    public function performCheck()
    {
        if ($this->canRunEvent('finish') && $this->isAllChecked()) {
            $this->runEvent('finish');
        } elseif ($this->canRunEvent('checking')) {
            $this->runEvent('checking');
        }
    }

    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function chargeItems()
    {
        return [];
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Business\Charge\Manager\ReturnPlanEntryManager($this);
        }

        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function getSortImage($box, $realCount = false)
    {
        $urls = [];

        $items = $box->items;
        $data = [];

        foreach ($items as $key => $item) {
            $row[] = $item;

            if (($key > 0 && ($key + 1) % 3 == 0) || $key + 1 == $items->count()) {
                $data[] = $row;
                $row = [];
            }
        }

        $scanedAt = null;

        if ($realCount) {
            // $box typeof WarehouseStorageBox
            $trackingNo = $box->tracking_no;
            $containerId = $box->container->join_container_id;

            if ($box->entryBox && $box->entryBox->entry->scan_order_at) {
                $scanedAt = \Carbon\Carbon::parse($box->entryBox->entry->scan_order_at)->format('Y-m-d');
            }
        } else {
            // $box typeof ReturnPlanEntryBox
            $trackingNo = $box->trackingNumber;
            $container = WarehouseStorageBox::where('tracking_no', $trackingNo)->first();
            $containerId = $container ? $container->container->join_container_id : '';

            if ($box->entry->scan_order_at) {
                $scanedAt = \Carbon\Carbon::parse($box->entry->scan_order_at)->format('Y-m-d');
            }
        }

        foreach ($data as $val) {
            $url = $this->sortImageUrl($val, $trackingNo, $containerId, $scanedAt);

            $urls[] = str_replace('|', '?', $url);
        }

        return $urls;
    }

    public function itemsToDescription($val, $trackingNo = null, $containerId = null)
    {
        // $firstLine = $trackingNo;
        $secondLine = [];
        // $thirdLine = $containerId;
        foreach ($val as $v) {
            $commodity = $v->commodity;
            if (!$commodity) {
                continue;
            }

            $secondLine[] = trim("{$commodity->barCode} * {$v->count}") . "\r\n";
        }

        return join('', $secondLine) . "\r\n";
    }

    public function sortImageUrl($val, $trackingNo, $containerId, $scanedAt = null)
    {
        $yOffset = 0;
        if ($scanedAt) {
            $yOffset = -70;
        }

        $desc = $this->itemsToDescription($val, $trackingNo, $containerId);
        $image = imagecreate(1200, 1800);
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        imagettftext($image, 120, 90, 220, 1600 + $yOffset, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $desc);
        imagettftext($image, 280, 90, 1100, 1600 + $yOffset, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $containerId);

        if ($scanedAt) {
            imagettftext($image, 80, 180, 1000, 1580, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $scanedAt);
        }

        imagettftext($image, 80, 180, 1000, 1700, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $trackingNo);
        $fileKey = 'sort-image-of-' . time();
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);
        imagedestroy($image);

        $year = date('Y');
        $month = date('m');
        $fileKey = "sort-images/{$year}/{$month}/sort-image-of-" . rand(1000, 9999) . '-' . $this->getOrderId();
        Helper::uploadOss($filePath, $fileKey);

        Helper::writeLog('rm_sort_image', $filePath);
        @unlink($filePath);

        $this->label_image_url = $fileKey;
        $originUrl = Helper::ossUrl($fileKey);

        return $originUrl;
    }

    public function trackings()
    {
        $boxes = $this->boxes()->select(['id as box_id', 'trackingNumber as tracking'])->get()->each->setAppends([]);

        return $boxes ? $boxes->toArray() : null;
    }

    // 构造并完成 退仓计划及其下的tracking和货物
    public static function build($entry, $boxAttributes, $boxItems)
    {
        return \DB::transaction(function () use ($entry, $boxAttributes, $boxItems) {
            try {
                $validate = Validator::make($boxAttributes, ReturnPlanEntryBox::$rules);
                if ($validate->fails()) {
                    throw new LogicException(Helper::trans("return-plan-entry.build.tracking-duplicate", [
                        'tracking' => $boxAttributes['trackingNumber']
                    ]));
                }

                $entryBox = $entry->boxes()->create($boxAttributes);
//                $entryBox->performCheck();

                $userId = null;

                foreach ($boxItems as $item) {
                    $commodity = Commodity::when(isset($item['barcode']), function ($query) use ($item) {
                            $query->where('barCode', $item['barcode']);
                    })->when(isset($item['id']), function ($query) use ($item) {
                        $query->where('id', $item['id']);
                    })
                        ->orderBy('id', 'asc')
                        ->first();
                    $userId = ($userId == null) ? $commodity->user_id : $userId;
                    if ($userId != $commodity->user_id) {
                        throw new LogicException(Helper::trans("return-plan-entry.build.different-customer", [
                            'barcode' => $commodity->barCode
                        ]));
                    }

                    $commodity->fixWidthLengthHeightWeight($item['length'], $item['height'], $item['width'], $item['weight']);
                    $entryBox->items()->create([
                        'commodity_id' => $commodity->id,
                        'count' => $item['count'],
                    ]);
                }

                return $entry;
            } catch (\Exception $ex) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $ex->getMessage()
                ]));
            }
        });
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


    public function performWarehouseCommodityAndUserRelation()
    {
        WarehouseUser::createWarehouseUserRelation($this->warehouse_id, $this->user_id);

        foreach ($this->items()->get() as $item) {
            WarehouseCommodity::createWarehouseCommodityRelation($this->warehouse_id, $item->commodity_id);
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        // 订单创建时，保存客户经理与订单初始状态到分成记录
        self::creating(function (ReturnPlanEntry $model) {
            $model->boxes_count = (int)$model->boxes_count;
            $warehouseId = $model->warehouse_id ?: Commodity::currentWarehouse();
            // 判断当前仓库是否支持
            FeatureControlService::checkWarehouseFeature($warehouseId, FeatureControlService::FEATURE_RETURN_CREATE);
        });

        self::created(function (ReturnPlanEntry $model) {
        });

        self::observe(UserDisableObserver::class);
    }

    public function getTotalItemsCountAttribute()
    {
        return $this->items->sum('count');
    }

    public function getTotalItemsRealCountAttribute()
    {
        return $this->items->sum('real_count');
    }
}
