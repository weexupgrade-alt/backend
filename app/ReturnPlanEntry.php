<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Inventory\AssignWarehouse;
use App\Traits\HasPriceTable;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\SoftDeletes;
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
 * @property-read int|null $boxes_count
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
                'label' => '订单号/跟踪号',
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
                    $this->performWarehouseHandleItems();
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

    /**
     * @param $unExistsBarCode
     * @return void
     * @deprecated 已经修改为对单个 box 进行计费
     */
    public function charge($unExistsBarCode = [])
    {
        Helper::deprecatedLog('ReturnPlanEntry.Charge');
        \DB::transaction(function () use ($unExistsBarCode) {
            // 所有box都checked时收费
            if ($this->isAllChecked()) {
                // 保存价格表
                $this->savePriceTable();

                // 计费以及扣费
                $chargeManager = $this->getChargeManager();
                $chargeManager->setMeta([
                    'warehouse_id' => $this->warehouse_id,
                    'is_inbound_first' => $this->is_inbound_first,
                ]);
                $chargeManager->doCharge();
            }

            if ($this->boxes->count() == 1) {
                // 只有一个箱子，且有异常条码时，异常条码也要计费
                // unExistsBarCode -> [{barcode: 'barcode_example', count: 1}]
                $box = $this->boxes[0];
                $box->unExistsBarcodes = $unExistsBarCode ?? [];
                $box->charge();
            } else {
                foreach ($this->boxes as $box) {
                    $box->charge();
                }
            }
            MessageHelper::createReturnPlanProcessedMessage($this->user_id, $this->entryId, $this->warehouse_id);
        });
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
            $this->chargeManager = new Services\Charge\Manager\ReturnPlanEntryManager($this);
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

    /**
     * @deprecated
     */
    public function labelParams($val, $trackingNo, $containerId)
    {
        \App\Helper::deprecatedLog('ReturnPlanEntry::labelParams');
        $desc = $this->itemsToDescription($val, $trackingNo, $containerId);

        $descB64 = str_replace('/', '_', str_replace('+', '-', base64_encode($desc)));

        $watermarkParams = [
            'g' => 'ne',
            'x' => '0',
            'y' => '100',
        ];
        $res = '';
        foreach ($watermarkParams as $k => $v) {
            $res .= '/' . $k . '/' . $v;
        }

        return '/watermark,text_' . $descB64 . '/fontsize/1800' . $res;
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
                    throw new LogicException("运单号:{$boxAttributes['trackingNumber']}重复，请检查");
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
                        throw new LogicException("订单内的货物{$commodity->barCode}属于不同客户, 请检查后重新提交");
                    }

                    $commodity->fixWidthLengthHeightWeight($item['length'], $item['height'], $item['width'], $item['weight']);
                    $entryBox->items()->create([
                        'commodity_id' => $commodity->id,
                        'count' => $item['count'],
                    ]);
                }

                return $entry;
            } catch (\Exception $ex) {
                throw new LogicException($ex->getMessage());
            }
        });
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can('admin.return-plan-entries.full-access', $currentWarehouse);
    }

    public function performWarehouseHandleItems()
    {
        DataScopePermission::createWarehouseHandleItem(
            $this->user_id,
            User::class,
            $this->warehouse_id,
            'return-plan-entries'
        );
        foreach ($this->items as $item) {
            DataScopePermission::createWarehouseHandleItem(
                $item->commodity_id,
                Commodity::class,
                $this->warehouse_id,
                'return-plan-entries'
            );
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        // 订单创建时，保存客户经理与订单初始状态到分成记录
        self::creating(function (ReturnPlanEntry $model) {
            $model->boxes_count = (int)$model->boxes_count;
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
