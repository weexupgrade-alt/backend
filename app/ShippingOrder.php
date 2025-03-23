<?php

namespace App;

use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Models\OutboundOrderLogistics;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Inventory\AssignWarehouse;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasPriceTable;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HasStateTable;
use App\Traits\ImagesToPdf;
use App\Traits\OrderMaterial;
use App\Traits\StateMachine;
use App\PackingMaterial;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class ShippingOrder
 * Shipping something from somewhere to somewhere
 * @property string|null $tracking_no
 * @property      string $type
 * @property      string|null $order_type
 * @property      string|null $charged_error
 * @property      string|\Carbon\Carbon|null $charged_failed_at
 * @property      \Illuminate\Support\Carbon|null $deleted_at
 * @property      string $package_type
 * @property      string $shipping_channel_key
 * @property boolean $is_transport
 * @property User $user
 * @property mixed $actual_weight
 * @method array chargeItems()
 * @package App
 * @property Collection|null $boxes
 * @property string|null $bill_third_party_account
 * @property string|null $bill_third_party_postal_code
 */
abstract class ShippingOrder extends LockableOrder implements ShippingOrderInterface, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasPriceTable;
    use SoftDeletes;
    use StateMachine;
    use AssignWarehouse;
    use HasSnowflakePrimary;
    use CurrencyStorage;
    use OrderMaterial;
    use HasStateTable;
    use ImagesToPdf;

    protected $api;
    protected $shipping_channel;
    protected $dimensions = null;

    public $chargeManager = null;
    public $chargeOrderType = null;
    public $transferCount = 0;
    public $backendTaskMark = null;
    public $backendTaskMarkLoaded = null;
    public $cached_trackings = null;
    public $cached_commodities = null;

    const STATE_DRAFT = 'draft';
    public const STATE_WAITING_FOR_SUB_BOX = 'waiting_for_sub_box';
    public const STATE_WAITING_FOR_CONFIRM_SUB_BOX = 'waiting_for_confirm_sub_box';
    public const STATE_WAITING_FOR_PACKING_SLIP = 'waiting_for_packing_slip';
    public const STATE_WAITING_FOR_TRACKING = 'waiting_for_tracking';
    public const STATE_WAITING_FOR_SHIP = 'waiting_for_ship';
    public const STATE_WAITING_FOR_MEASUREMENT = 'waiting_for_measurement';// 待测量 - 几何设备测量
    const STATE_UNCHARGED = 'uncharged';
    const STATE_CHARGING = 'charging';
    const STATE_FINISHED = 'finished';

    public const CACHE_FIELD_TRACKINGS = 'cached_trackings';
    public const CACHE_FIELD_COMMODITIES = 'cached_commodities';

    public const TYPE_RETURN_ORDER = 'return_order';

    public const PACKAGE_TYPE_CUSTOM = 'custom'; //添加包材（仓库自选）
    public const PACKAGE_TYPE_PLASTIC = 'plastic'; //添加塑料袋（仓库自选）
    public const PACKAGE_TYPE_BUBBLE = 'bubble'; //添加气泡袋（仓库自选）
    public const PACKAGE_TYPE_BOX = 'box'; //添加纸箱（仓库自选）
    public const PACKAGE_TYPE_NULL = null; // 不添加包材

    public const SORT_AREA_RACK = 'rack';
    public const SORT_AREA_STACK = 'stack';
    public const SORT_AREA_MIX = 'mix';

    public const SOURCE_FBA = 'fba';
    public const SOURCE_WAYFAIR = 'wayfair';
    public const SOURCE_HOMEDEPOT = 'homedepot';
    public const SOURCE_OVERSTOCK = 'overstock';
    public const SOURCE_OTHER = 'other';
    public const SOURCE_VC = 'vc';

    public const TYPE_TRANSFER = 'transfer';               // 批量中转
    public const TYPE_CUSTOMER_LABEL = 'customer_label';   // 三方面单（上传）
    public const TYPE_BILL_TO_THIRD = 'bill_to_third';     // 三方面单（直连）
    public const TYPE_VC = 'vc';                           // VC
    public const TYPE_OUTBOUND_ORDER = 'outbound_order'; // 小包订单

    public const SCAN_MEASUREMENT_AT = 'scan_measurement_at';//扫描测量时间

    protected static $typeSourceMap = [
        self::TYPE_TRANSFER => [
            self::SOURCE_FBA,
            self::SOURCE_OTHER,
        ],
        self::TYPE_CUSTOMER_LABEL => [
            self::SOURCE_WAYFAIR,
        ],
        self::TYPE_BILL_TO_THIRD => [
            self::SOURCE_HOMEDEPOT,
            self::SOURCE_OVERSTOCK,
        ],
        self::TYPE_VC => [
            self::SOURCE_VC,
        ],
    ];


    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id' => '出库单',
        'trackingNo' => 'trackingNo',
        'length' => '长',
        'width' => '宽',
        'height' => '高',
        'unit' => '尺寸单位',
        'dimensionImageSrc' => '尺寸照片',
        'parcelImageSrc' => '包裹照片',
    ];
    // 批量确认时，临时记录BackendTask的模型ID
    public $backendTaskId = null;

    protected $fillable = [
        'shipping_channel_key',
        'shipping_channel_meta',
        'tracking_no',
        'ref_no',
        'package_type',
        'weight',
        'remark',
        'shop_name',
        'scan_order_at',
        'is_package',
        'is_imported',
        'erp_order_id',
        'erp_name',
        'warehouse_id',
        'user_id',
        'delivery_info',
        'delivered_time',
        'delivery_expired',
        'arrived_shipping_time',
        'shopify_order_id',
        'order_type',
        'state',
        'remark',
        'sort_area',
        'dimension_info',
        'packing_slip_url',
        'bill_of_landing',
        'reference_1',
        'reference_2',
    ];

    protected $casts = [
        'label_response' => 'json',
        'meta' => 'json',
        'additional_charges' => 'json',
        'price_table' => 'json',
        'addtion_price_table' => 'array',
        'state_table' => 'array',
        'transport_meta' => 'array',
        'charged_meta' => 'json',
        'shipping_channel_meta' => 'json',
        'dimension_info' => 'json',
        'ship_from' => 'json',
    ];

    protected $appends = [
        'fule_rate',
        'service_charge_rate',
        'price_table',
        'width',
        'length',
        'height',
        'prices_table',
        'has_volume_weight',
        'actions',
        'show_state',
    ];

    public static function getFilters()
    {
        return [
            self::warehouseFilter(),
            [
                'type' => 'text',
                'name' => 'queryUserId',
                'label' => 'user_id',
                'validations' => [
                    'isNumeric' => true
                ]
            ],
            [
                'type' => 'tag',
                'name' => 'queryMultiOrderId',
                'label' => 'filter.barCode',
            ],
            [
                'type' => 'tag',
                'label' => '订单号/运单号',
                'name' => 'multiOrderIdOrTrackingNo',
            ],
            [
                'type' => 'tag',
                'name' => 'SKU',
                'label' => 'filter.SKU',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'name' => 'queryRefNo',
                'label' => 'ref_no',
            ],
            [
                'type' => 'select',
                'label' => 'type',
                'name' => 'search-equals-type',
                'options' => 'enums.bulk.outbound-order.newtype',
            ],
            self::shippingChannelFilter(),
            self::filterDate(),
            [
                'type' => 'select',
                'name' => 'queryState',
                'label' => 'order_status',
                'options' => 'models.outbound-order.state',
            ],
            [
                'type' => 'select',
                'name' => 'queryTrackingStatus',
                'label' => 'tracking_status',
                'options' => [
                    [
                        'label' => '已取件',
                        'value' => '已取件',
                    ],
                    [
                        'label' => '转运中',
                        'value' => '转运中',
                    ],
                    [
                        'label' => '已接收',
                        'value' => '已接收',
                    ],
                    [
                        'label' => '在途',
                        'value' => '在途',
                    ],
                    [
                        'label' => '外出投递',
                        'value' => '外出投递',
                    ],
                    [
                        'label' => '送达',
                        'value' => '送达',
                    ],
                ],
            ],
            [
                'type' => 'select',
                'name' => 'queryIsMultiOrder',
                'label' => 'filter.is-multi-order',
                'options' => 'enums.bool',
            ],
            [
                'type' => 'select',
                'name' => 'isOutOfStock',
                'label' => 'filter.out_of_stock',
                'options' => 'enums.boolean',
            ],
            [
                'type' => 'select',
                'label' => 'printed',
                'name' => 'is_printed',
                'options' => 'enums.bool',
            ],
            [
                'type' => 'select',
                'label' => 'custom_channel',
                'name' => 'custom_channel',
                'options' => 'enums.bool'
            ]
        ];
    }

    public const CONFIRM_IN_HTTP = 'http';
    public const CONFIRM_IN_BTASK = 'btask';

    // 这个变量记录在哪里确认的订单，以便决定何种方式执行 accounting_inventory 事件
    public $confirmIn = self::CONFIRM_IN_HTTP;

    public function setConfirmIn($value)
    {
        $this->confirmIn = $value;
    }

    /**
     * 在一些情况下会提前查出来了渠道配置，那么在这里进行更换
     * @param $shippingChannel
     * @return void
     */
    public function setShippingChannel($shippingChannel): void
    {
        $this->shipping_channel = $shippingChannel;
    }

    public static function calcOrderId($user_id)
    {
        $today = date('ymd');
        $namespace = 'order' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);

        return static::getOrderIdPrefix() . $user_id . $today . $id;
    }

    public function scopeByTracking($query, $tracking)
    {
        return $query->where('orderId', $tracking)->orWhere('tracking_no', $tracking);
    }

    public function scopeByMultiTrackings($query, $trackings)
    {
        return $query->whereIn('orderId', $trackings)->orWhereIn('tracking_no', $trackings);
    }

    public function scopeByRefNo($query, $ref_no)
    {
        return $query->where('ref_no', 'like', '%' . $ref_no . '%');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public static function canDeleteStates()
    {
        return [
            static::STATE_DRAFT,
            static::STATE_WAITING_FOR_SORT,
        ];
    }

    public static function adminCanDeleteStates()
    {
        $r = static::canDeleteStates();
        $r[] = static::STATE_SORTING;
        $r[] = static::STATE_SORTED;
        return $r;
    }

    public static function canNotDeleteStates()
    {
        return [
            static::STATE_WAITING_FOR_TRACKING,
            static::STATE_WAITING_FOR_SHIP,
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
        ];
    }

    public static function adminCanNotDeleteStates()
    {
        return [
            static::STATE_UNCHARGED,
            static::STATE_FINISHED,
        ];
    }

    public static function sourceToType(string $source)
    {
        $type = null;
        foreach (static::$typeSourceMap as $t => $v) {
            if (in_array($source, $v)) {
                $type = $t;
                break;
            }
        }
        if (is_null($type)) {
            throw new \Exception('no such source defined int type map: ' . $source);
        }
        return $type;
    }

    public static function typesForScan()
    {
        return [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ];
    }


    public function scopeConfirmed($query)
    {
        return $query->whereIn('state', [
            static::STATE_ACCOUNTING_INVENTORY,
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
        ]);
    }

    public function scopeCanDeleted($query)
    {
        return $query->whereIn('state', static::canDeleteStates());
    }

    public function scopeAdminCanDeleted($query)
    {
        return $query->whereIn('state', static::adminCanDeleteStates());
    }

    public function scopeDecideTrashed($query)
    {
        if (AdminUser::isSuperAdmin()) {
            return $query->withTrashed();
        } else {
            return $query;
        }
    }

    // 用户看到的 已确认状态
    public function isUserConfirmedState()
    {
        return in_array($this->state, [
            static::STATE_ACCOUNTING_INVENTORY,
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
        ]);
    }

    public function isShowUserState()
    {
        return in_array($this->state, [
            static::STATE_DRAFT,
            static::STATE_CONFIRMING,
            static::STATE_ACCOUNTING_INVENTORY,
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
            static::STATE_SORTED,
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
            BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
            BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
        ]);
    }

    public function adminCanDelete()
    {
        return in_array($this->state, static::adminCanDeleteStates()) && is_null($this->deleted_at);
    }

    /**
     * 是否可以导出分箱
     * 当前只有批量中转订单有分箱
     * @return bool
     */
    public function canExportSubox()
    {
        if ($this->isTransfer()) {
            return !in_array(
                $this->state,
                [
                    static::STATE_DRAFT,
                    static::STATE_WAITING_FOR_SUB_BOX,
                    static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                ]
            );
        }
        return false;
    }

    // 可打印拣货单
    public function canPrintBatch($force = null)
    {
        $state = $force ?: $this->state;
        return in_array(
            $state,
            [
                static::STATE_WAITING_FOR_SUB_BOX,
                static::STATE_WAITING_FOR_TRACKING,
                static::STATE_WAITING_FOR_SHIP,
            ]
        );
    }

    /**
     * @return bool
     * @deprecated 未查到有调用
     */
    public function canCacheShippingCharge()
    {
        \App\Helper::deprecatedLog('ShippingOrder::canCacheShippingCharge');
        return in_array(
            $this->state,
            [
                static::STATE_WAITING_FOR_TRACKING,
                static::STATE_WAITING_FOR_SHIP,
                // static::STATE_UNCHARGED,
            ]
        );
    }

    // 最早可打印拣货单时间
    public function canPrintBatchAt()
    {
        $target = null;

        if (!$this->state_table) {
            return null;
        }

        foreach ($this->state_table as $state => $time) {
            if ($this->canPrintBatch($state)) {
                if (is_null($target)) {
                    $target = Carbon::now();
                }

                $tmp = Carbon::parse($time);
                if ($target->isAfter($tmp)) {
                    $target = $tmp;
                }
            }
        }

        if ($target) {
            // 指定时区
            $target = $target->setTimezone(config('app.timezone'));
        }

        return $target;
    }

    // 可打印分箱单
    public function canPrintSubBox()
    {
        return $this->order_type == self::TYPE_TRANSFER && in_array(
            $this->state,
            [
                static::STATE_WAITING_FOR_TRACKING,
                static::STATE_WAITING_FOR_SHIP,
                static::STATE_FINISHED,
            ]
        );
    }

    // 可打印条码水印
    public function canMarkBarcodes()
    {
        return in_array(
            $this->order_type,
            [
                static::TYPE_CUSTOMER_LABEL,
                static::TYPE_BILL_TO_THIRD,
            ]
        );
    }

    public function canDuplicate()
    {
        if ($this->order_type == static::TYPE_TRANSFER && $this->is_transport) {
            return false;
        }
        return in_array(
            $this->order_type,
            [
                static::TYPE_OUTBOUND_ORDER,
                static::TYPE_BILL_TO_THIRD,
                static::TYPE_TRANSFER
            ]
        );
    }

    public function canGetLabel()
    {
        return $this->order_type != static::TYPE_CUSTOMER_LABEL;
    }

    // 支持批量打印的大宗订单类型
    public static function batchPrintStates()
    {
        return [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ];
    }

    /**
     * @return bool
     * 是否是第三方上传和直连
     * note：当前类，类似这种判断的代码还要好几个，后面可以重构调用此方法
     */
    public function isThird()
    {
        return in_array($this->order_type, [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ]);
    }

    /**
     * @return bool
     * 是否批量中转订单
     */
    public function isTransfer()
    {
        return $this->order_type == self::TYPE_TRANSFER;
    }

    /**
     * @return bool
     * 是否 非批量中转订单
     */
    public function isNotTransfer()
    {
        return !$this->isTransfer();
    }

    /**
     * 有时候需要静态调用，判断类型是否是第三方上传和直连
     */
    public static function isThirdStatic($type)
    {
        return in_array($type, [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ]);
    }

    public function hasScanOrderAt()
    {
        return in_array($this->state, [
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
        ]);
    }

    public function hasSorted()
    {
        return in_array($this->state, [
            static::STATE_SORTED,
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED,
        ]);
    }

    public function humanState()
    {
        switch ($this->state) {
            case static::STATE_SORTED:
                return trans('outbound-orders.sorted');
            case static::STATE_DRAFT:
                return trans('outbound-orders.draft');
            case static::STATE_CONFIRMING:
                return trans('outbound-orders.confirming');
            case static::STATE_ACCOUNTING_INVENTORY:
                return trans('outbound-orders.accounting-inventory');
            case static::STATE_WAITING_FOR_SORT:
                return trans('outbound-orders.waiting-for-sort');
            case static::STATE_SORTING:
                return trans('outbound-orders.sorting');
            case static::STATE_UNCHARGED:
                return trans('outbound-orders.sorted') . ' ' . trans('outbound-orders.uncharged');
            case static::STATE_CHARGING:
                return trans('outbound-orders.charging');
            case static::STATE_FINISHED:
                return trans('outbound-orders.completed');
            case self::STATE_DRAFT: // 草稿
                return trans('outbound-orders.draft');
            case LockableOrder::STATE_SORTING: // 分拣中
                return trans('outbound-orders.sorting');
            case LockableOrder::STATE_SORTED: // 已分拣
                return trans('outbound-orders.sorted');
            case self::STATE_UNCHARGED: // 未收费
                return trans('outbound-orders.uncharged');
            case self::STATE_CHARGING: // 扣费中
                return trans('outbound-orders.charging');
            case LockableOrder::STATE_ACCOUNTING_INVENTORY: // 核算库存中
                return trans('outbound-orders.accounting_inventory');
            case LockableOrder::STATE_CONFIRMING: // 确认中
                return trans('outbound-orders.confirming');
            case LockableOrder::STATE_WAITING_FOR_SORT: // 等待分拣
                return trans('outbound-orders.waiting_for_sort');
            case self::STATE_WAITING_FOR_SHIP: // 等待发货
                return trans('outbound-orders.waiting_for_ship');
            case self::STATE_WAITING_FOR_SUB_BOX: // 等待分箱
                return trans('outbound-orders.waiting_for_sub_box');
            case self::STATE_WAITING_FOR_CONFIRM_SUB_BOX: // 等待确认分箱
                return trans('outbound-orders.waiting_for_confirm_sub_box');
            case self::STATE_WAITING_FOR_TRACKING: // 等待tracking
                return trans('outbound-orders.waiting_for_tracking');
            case self::STATE_WAITING_FOR_PACKING_SLIP: // 等待上传箱唛
                return trans('outbound-orders.waiting_for_packing_slip');
        }
    }

    /**
     * @param $air
     * @deprecated 未查到有调用
     */
    public static function humanStateAir($air)
    {
        \App\Helper::deprecatedLog('ShippingOrder::humanStateAir');
        switch ($air) {
            case static::STATE_SORTED:
                return trans('outbound-orders.sorted');
            case static::STATE_DRAFT:
                return trans('outbound-orders.draft');
            case static::STATE_CONFIRMING:
                return trans('outbound-orders.confirming');
            case static::STATE_ACCOUNTING_INVENTORY:
                return trans('outbound-orders.accounting-inventory');
            case static::STATE_WAITING_FOR_SORT:
                return trans('outbound-orders.waiting-for-sort');
            case static::STATE_SORTING:
                return trans('outbound-orders.sorting');
            case static::STATE_UNCHARGED:
                return trans('outbound-orders.sorted') . ' ' . trans('outbound-orders.uncharged');
            case static::STATE_CHARGING:
                return trans('outbound-orders.charging');
            case static::STATE_FINISHED:
                return trans('outbound-orders.completed');
        }
    }

    public function getActionsAttribute()
    {
        // view 查看
        // edit 修改
        // delete 删除
        // confirm 确认订单
        // cancel-confirm 撤为草稿
        // edit-tracking 补充物流信息
        // charging 扣费
        // print 打印
        // edit-price 补充价格信息
        // charging 扣费
        // sub-box 分箱
        // show-box 查看分箱结果
        // confirm-box 确认分箱结果
        // revert-box 申请重新分箱
        // export-box 导出分箱
        // upload-packing-slip 上传箱唛
        // edit-mark 添加备注

        if (starts_with(Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getShowStateAttribute()
    {
        $showState = null;
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->deleted_at) {
            return 'deleted';
        }

        if (!empty($backendTaskMark['action'])) {
            switch ($backendTaskMark['action']) {
                case 'confirm':
                    $showState = 'confirming';
                    break;
                case 'to_lock_and_sort':
                    $showState = 'confirming';
                    break;
                case 'delete':
                    $showState = 'deleting';
                    break;
            }
        }

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            if ($backendTaskMark['action'] === 'confirm') {
                return 'confirming';
            }
            return $this->state;
        }


        if ($this->isShowUserState()) {
            $showState = $this->state;
        }

        return $showState;
    }

    //分拣ID
    public function getSortIndexAttribute()
    {
        //重构出库单的分拣ID计算方法，修复 Label 合并后的顺序错乱问题 https://github.com/zipto/backend-app/issues/2983
        return $this->items->first()->backlogs()->min('container.container_id');
    }

    public function getHasVolumeWeightAttribute()
    {
        $channel = $this->getShippingChannel();

        if (!$channel) {
            return false;
        }

        $attributes = $channel->toArray();

        return !empty($attributes['vol_weight_parameter']) ? true : false;
    }

    /**
     * 物流状态
     */
    public function logistics()
    {
        $this->morphMany(OutboundOrderLogistics::class, 'order');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\MorphOne
     */
    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    /**
     * 扣费
     * IChargeable implements.
     *
     * @throws LogicException
     * @throws UserStatementException
     */
    public function charge()
    {
        $this->refresh();

        if ($this->state == static::STATE_CHARGING) {
            throw new LogicException('订单扣费中，无法重复扣费');
        }
        if ($this->state == static::STATE_FINISHED) {
            throw new LogicException('订单已完成，无法重复扣费');
        }

        if (!$this->canRunEvent('run_charge')) {
            throw new LogicException('订单不是已分拣或未扣费状态, 无法扣费..');
        }
        // 扣费中状态
        $this->runEvent('run_charge');

        $queue = 'charge';
        $firstCommodityId = null;
        if (count($this->items) > 0) {
            $firstCommodityId = $this->items->first()->commodity_id;
            $queue = 'charge-' . $firstCommodityId % 2;
        }
        // 分发到待扣费队列
        Jobs\ChargeJob::dispatch($this, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue($queue)->afterCommit();
        Helper::WriteLog('charging_queue', '[ShippingOrder->charge] dispatch OrderId=' . $this->orderId . ' firstCommodityId=' . $firstCommodityId . ' queue=' . $queue);
    }

    // IChargeable implements
    public function revertCharge($errorMessage)
    {
        $this->charged_error = $errorMessage;
        $this->charged_failed_at = Carbon::now();
        $this->save();

        $this->runEvent('revert_charge');
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function getServiceChargeRateAttribute()
    {
        return $this->getServiceChargeRate();
    }

    public function getFuleRateAttribute()
    {
        return $this->getFuleRate();
    }

    // 小包运费折扣
    public function getShippingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $this->shipping_channel_key
        );
    }

    // 小包处理费折扣
    public function getProcessingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }

    // 小包包材费折扣
    public function getPackageChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }


    public function getServiceChargeRate()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('service_charge_rate') : 0;
    }

    public function getFuleRate()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('fule_rate') : 0;
    }

    /**
     * @return bool
     * @throws LogicException
     * @deprecated 没有哪个渠道配置了： label_watermark_params.barCode 属性
     */
    public function needBarCodeOnLabel()
    {
        \App\Helper::deprecatedLog('needBarCodeOnLabel');
        return $this->getShippingChannel() && isset($this->getShippingChannel()->getAttribute('label_watermark_params')['barCode']);
    }

    public function hasPriceBeforeLabel()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('has_price_before_label') : false;
    }

    public function returnOrderIDLabel()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('return_order_id_label') : false;
    }

    public function isShippingLabelRequired()
    {
        $shippingChannel = $this->getShippingChannel();
        // 渠道返回label必填 == 非自定义渠道 && 渠道接口不是void
        return !$this->isUserDefinedChannelOrder()
            && $shippingChannel->getAttribute('api') != 'void';
    }

    public function isUserDefinedChannelOrder()
    {
        // 去掉渠道显性判断 PAC_SS 3. 是否用户自定义渠道
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel && $shippingChannel->isUserDefined(); /** @phpstan-ignore-line */
    }

    // 弃用
    // public function isUPSGrdChannelOrder()
    // {
    //     return $this->shipping_channel_key == 'UPS_GRD';
    // }

    public function canEditOrderManually()
    {
        // 去掉渠道显性判断 PAC_SS 4. 是否可以手动修改订单
        // 去掉渠道显性判断 ZIPTO_HD_LTL 3. 是否可以手动修改订单
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel && $shippingChannel->canEditOrderManually(); /** @phpstan-ignore-line */
    }

    public function getPricesTableAttribute()
    {
        return $this->userViewPriceTable();
    }

    // IChargeable implements
    public function saveChargedMeta($meta)
    {
        $this->charged_meta = $meta;
        $this->save();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        return null;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }

    public function getShippingChannelMeta()
    {
        return $this->shipping_channel_meta;
    }

    public function isSigcon()
    {
        return isset($this->shipping_channel_meta['service']) && $this->shipping_channel_meta['service'] == ShippingChannel::SERVICE_SIGCON;
    }

    public function isBillThirdParty()
    {
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();
        // 去掉渠道显性判断 UPS_GRD 6. 是否为 api 设置 bill thrid party 信息 是
        // FBA或Other 且订单来自2号或3号仓库
        if (($this->order_type == static::TYPE_OUTBOUND_ORDER) && in_array($this->warehouse_id, [2, 3]) && $shippingChannel->isSetBillThirdPartyInApi()) {
            return true;
        }

        // 如果是 三方直连
        if ($this->order_type == static::TYPE_BILL_TO_THIRD && $shippingChannel->validateThirdPartyAccount($this)) {
            return true;
        }

        return false;
    }

    public function userViewPriceTable()
    {
        // 取消遍历 原样返回   msg:20250305 微信群确定
        return $this->price_table;
//        $priceTable = $this->price_table;

//        if (!isset($priceTable['items'])) {
//            return $priceTable;
//        }
//
//        $baseChargeIndex = null;
//        $serviceChargeIndex = null;
//
//        foreach ($priceTable['items'] as $index => $item) {
//            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
//            if ($item['name'] == '服务费') {
//                $serviceChargeIndex = $index;
//            }
//
//            if ($item['name'] == '基础运费' || $item['name'] == '运费') {
//                $baseChargeIndex = $index;
//            }
//        }
//
//        if ($serviceChargeIndex) {
//            $priceTable['items'][$baseChargeIndex]['price'] += $priceTable['items'][$serviceChargeIndex]['price'];
//            $priceTable['items'][$baseChargeIndex]['base'] += $priceTable['items'][$serviceChargeIndex]['price'];
//            unset($priceTable['items'][$serviceChargeIndex]);
//        }
//
//        $res = $priceTable;
//        $res['items'] = collect($priceTable['items'])->values();
//        return $res;
    }

    public function getPriceTableItem($name)
    {
        $priceTable = $this->price_table;
        if (is_null($priceTable)) {
            return null;
        }

        if (!isset($priceTable['items'])) {
            return null;
        }

        // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
        $name1 = $name;
        if ($name == ChargeManager::getChargeName('CHARGE_NAME_SHIPPING')) {
            $name1 = '基础运费';
        } elseif ($name == ChargeManager::getChargeName('CHARGE_NAME_PACKING')) {
            $name1 = '包装费';
        }

        foreach ($priceTable['items'] as $item) {
            if ($item['name'] == $name || $item['name'] == $name1) {
                return $item;
            }
        }

        return null;
    }

    public function getPriceTableItemPrice($name, $base = false)
    {
        $item = $this->getPriceTableItem($name);

        if (is_null($item)) {
            return null;
        }

        // 返回 折扣前价格 或 折扣后价格
        return $base ? $item['base'] : $item['price'];
    }

    public function itemsWeight()
    {
        $items = $this->items;
        if ($items->isEmpty()) {
            /** @psalm-suppress UndefinedThisPropertyFetch */
            $items = $this->hasManyItems; /** @phpstan-ignore-line ,因为这里 hasManyItem 后面会去掉 */
        }
        return static::itemsSumWeight($items);
    }

    public function itemsValue()
    {
        return static::itemsSumValue($this->items);
    }

    public static function itemsSumValue($items)
    {
        return $items->reduce(function ($carry, $item) {
            $declareValue = $item->commodity ? $item->commodity->declareValue : 0;
            return ($declareValue * $item->count) + $carry;
        }, 0);
    }

    /**
     * @param $items Collection
     * @return float
     */
    public static function itemsSumWeight($items)
    {
        if (!$items) {
            return 0;
        }
        return $items->reduce(function ($carry, $item) {
            $weight = $item->commodity ? $item->commodity->weight : 0;
            return ($weight * $item->count) + $carry;
        }, 0);
    }

    /**
     * @param $items Collection
     * @param $packageType string
     * @param $warehouse App\Warehouse
     * @return float
     */
    public static function itemsSumWeightWithPackage($items, $packageType, $warehouse)
    {
        $itemsWeight = static::itemsSumWeight($items);
        $packingMaterialsConfig = config('packing_materials');
        $packingMaterialBarcode = $packingMaterialsConfig['package_map'][$warehouse->currency][$packageType] ?? false;
        if ($packingMaterialBarcode) {
            $allPackingMaterials = Cache::remember('allPackingMaterials', 60, function () {
                return PackingMaterial::all(); // 从数据库中获取所有包材
            });
            $packingMaterial = $allPackingMaterials->firstWhere('barcode', $packingMaterialBarcode);
            $itemsWeight += $packingMaterial ? floatval($packingMaterial->weight) : 0;
        }
        return $itemsWeight;
    }


    public function getWeightAttribute()
    {
        return $this->itemsWeight();
    }

    public function getLengthAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['length'];
    }

    public function getWidthAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['width'];
    }

    public function getHeightAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['height'];
    }

    public function getTotalVolumeAttribute()
    {
        return static::getTotalVolume($this);
    }

    /**
     * 计算总体积 所有产品的体积计算后累加
     */
    public static function getTotalVolume($model)
    {
        $totalVolume = 0;  //总体积

        foreach ($model->items as $item) {
            $length = $item->commodity ? $item->commodity->length : 0;
            $width = $item->commodity ? $item->commodity->width : 0;
            $height = $item->commodity ? $item->commodity->height : 0;
            //总体积计算
            $totalVolume += ($length * $width * $height) * $item->count;
        }

        return $totalVolume;
    }

    /**
     * 新的长宽高算法
     */
    public static function getDimensions($model)
    {
        if (!isset($model->items)) {
            $class = $model::class;
            $msg = '尺寸校正失败';
            $msg .= '，模型：' . $class;
            if (isset($model->id)) {
                $msg .= '，ID：' . $model->id;
            }
            throw new LogicException($msg);
        }

        $items = $model->items;
        //初始化最大长宽高
        $maxLength = $maxWidth = $maxHeight = 0;

        //初始化长宽高
        $length = $width = $height = 0;

        $totalVolume = 0;  //总体积

        foreach ($items as $item) {
            $length = $item->commodity ? $item->commodity->length : 0;
            $width = $item->commodity ? $item->commodity->width : 0;
            $height = $item->commodity ? $item->commodity->height : 0;

            //校正长宽高
            [$length, $width, $height] = \App\Helper::dimensionsCorrect($length, $width, $height);
            //高度叠加
            $height = $height * $item->count;
            //再次校正长宽高
            [$length, $width, $height] = \App\Helper::dimensionsCorrect($length, $width, $height);
            //最大长度
            $maxLength = max($maxLength, $length);
            //总体积计算
            $totalVolume += ($length * $width * $height);
        }

        if (count($items) == 1) {
            //只有一个产品，返回校正后的宽和高
            $maxWidth = $width;
            $maxHeight = $height;
        } else {
            //宽与高按照 总体积/最长边 的平方根 向上取整
            if ($maxLength != 0) {
                $maxHeight = $maxWidth = ceil(sqrt($totalVolume / $maxLength));
            }
        }

        list($maxLength, $maxWidth, $maxHeight) = Helper::fixAllDimensions($maxLength, $maxWidth, $maxHeight, 'shipping-order', $model);

        [$maxLength, $maxWidth, $maxHeight] = \App\Helper::dimensionsCorrect($maxLength, $maxWidth, $maxHeight);

        return [
            'length' => $maxLength,
            'width' => $maxWidth,
            'height' => $maxHeight
        ];
    }

    /**
     * get order weight in g
     * @return float
     */
    public function weightG()
    {
        $weight = $this->getWeightAttribute();
        return $weight;
    }


    /**
     * get order volume weight
     *
     * @param integer|float $volWeightParameter
     * @return float
     * @deprecated 未查到有调用
     */
    public function getVolumeWeight($volWeightParameter)
    {
        \App\Helper::deprecatedLog('ShippingOrder::getVolumeWeight');
        $volume = $this->calcVolume(); // 体积 立方厘米
        // 处以体积参数后 单位为kg 转换为g
        return round($volume / $volWeightParameter, 2) * 1000;
    }

    /**
     * calc order volume according order width\length and height
     *
     * @return float
     */
    public function calcVolume()
    {
        return $this->getLengthAttribute() * $this->getWidthAttribute() * $this->getHeightAttribute();
    }

    public function getWarehouseId()
    {
        return $this->warehouse_id;
    }

    public function getBillThirdParty()
    {
        if (!$this->bill_third_party_account || !$this->bill_third_party_postal_code) {
            if ($this->order_type == static::TYPE_BILL_TO_THIRD) {
                throw new LogicException('bill third party account required.');
            }
            return [];
        }

        return [
            'bill_third_party_account' => $this->bill_third_party_account,
            'bill_third_party_postal_code' => $this->bill_third_party_postal_code,
        ];
    }

    /**
     * update order's label image url and tracking number
     * @param $labelUrl
     * @param $trackingNumber
     * @param $totalCharge
     */
    public function updateLabel($labelUrl, $trackingNumber, $totalCharge = null, $is_residence = 0)
    {
        $this->label_image_url = $labelUrl;
        $this->tracking_no = $trackingNumber;

        if ($totalCharge) {
            $this->shipping_charge = $totalCharge;
        }

        // 更新地址是否为住宅
        $address = $this->shipToAddress();
        if ($address && isset($address->is_residence)) { //像return_order 的 address ，因为是发往仓库，并没有 is_residence 字段，所以用 isset 判断下
            $address->is_residence = $is_residence ? 1 : 0;
            $address->save();
        }

        $this->label_fetched = true;
        $this->save();
    }

    /**
     * fetch order's label image and tracking number
     * from logistics provider api
     *
     * @return
     */
    public function getLabel()
    {
        Log::info("开始获取Label，渠道：{$this->shipping_channel_key}");
        $api = $this->getChannelApi();

        if ($this->isBillThirdParty()) {
            $api->setBillThirdPartyInApi($this->order_type);
        }

        $result = $api->getLabel();

        $result_json = json_encode($result);
        Log::info("获取Label 结果: {$result_json}");

        if ($result) {
            $this->updateLabel($result['labelUrl'], $result['trackingNumber'], $result['totalCharge'] ?? null, $result['isResidential'] ?? 0);
        }

        return $this;
    }

    /**
     * get order's shipping label image url
     *
     * @return string | null
     */
    public function getLabelImageUrlAttribute()
    {
        if (!$this->getShippingChannel() && $this->order_type != self::TYPE_CUSTOMER_LABEL) { // 三方上传，是没有渠道的， 但是有 label
            return null;
        }

        if (isset($this->attributes['label_image_url']) && $this->attributes['label_image_url']) {
            $originUrl = Helper::ossUrl($this->attributes['label_image_url']);

            if ($this->isUserDefinedChannelOrder()) {
                return $originUrl;
            }
            // 这里会加一个裁剪参数 https://cdn-assets.iannil.net/label-of-images/2023/11/label-image-of-1071-R825282311060017?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800
            // 但是前端是直接展示的 不知道这部分代码还有没有用
            return $originUrl . '?' . $this->labelCropParams();
        } else {
            return null;
        }
    }

    /**
     * @desc 保存 label_image_url 时，将 oss 路径转换为相对路径
     * @param $value
     * @return void
     */
    public function setLabelImageUrlAttribute($value): void
    {
        $this->attributes['label_image_url'] = Helper::ossPath($value);
    }

    public function getRawLabelImageUrlAttribute()
    {
        if (isset($this->attributes['label_image_url']) && $this->attributes['label_image_url']) {
            return Helper::ossUrl($this->attributes['label_image_url']);
        } else {
            return null;
        }
    }

    /**
     * Label图片 旋转 缩放 裁剪处理
     */
    public function labelCropParams()
    {
        $shippingChannel = $this->getShippingChannel();
        if (is_null($shippingChannel)) {
            return null;
        }

        $labelImageParams = $shippingChannel->labelImageParams();

        if (is_null($labelImageParams)) {
            return null;
        }

        return 'x-oss-process=image/' . $labelImageParams;
    }

    /**
     * get this order's shipping channel object according to order's shipping chanel key
     *
     * @return \App\ShippingChannel|null
     * @throws LogicException
     */
    public function getShippingChannel($usePool = false)
    {
        if (isset($this->shipping_channel) && $this->shipping_channel->getAttribute('key') == $this->shipping_channel_key) {
            return $this->shipping_channel;
        }

        if ($usePool && !empty($this->user_id) && !empty($this->warehouse_id)) {
            $this->shipping_channel = ShippingChannel::getFromPool(
                $this->shipping_channel_key,
                $this->user_id,
                $this->warehouse_id,
                true
            );
        } else {
            $this->shipping_channel = ShippingChannel::get(
                $this->shipping_channel_key,
                $this->user_id,
                $this->warehouse_id,
                true
            );
        }

        if (!$this->shipping_channel) {
            return null;
        }

        return $this->shipping_channel;
    }

    public function getTrackUrl()
    {
        if (is_null($this->getShippingChannel())) {
            return null;
        }

        if (is_null($this->tracking_no)) {
            return null;
        }

        return $this->getShippingChannel()->getTrackUrl($this->tracking_no);
    }

    /**
     * get this order's shipping price
     *
     * @param bool $withChannel
     * @return mixed
     * @throws LogicException
     */
    public function getShippingPrice($withChannel = false)
    {
        // 获取Label时同时从接口处获得了运费，则直接使用接口返回的运费
        if ($this->shipping_charge) {
            // return $this->shipping_charge;
        }

        $channel = $this->getShippingChannel();

        if (is_null($channel)) {
            throw new LogicException('Cant get shipping channel', 200);
        }

        $res = $channel->getShippingPrice($this);
        $chargeable = $channel->getChargeable();

        if (is_null($res)) {
            throw new LogicException('Cant calc shipping price of order', 200);
        }

        Helper::WriteLog('zipto_charging', $chargeable);

        if ($withChannel) {
            return ["shipping_price" => $res, "channel" => $channel];
        }

        return $res;
    }

    abstract public function getCustomPostalCode();

    abstract public function getCustomCountryCode();

    abstract public static function getOrderIdPrefix();

    abstract protected function getAdminActions();

    abstract protected function getUserActions();

    abstract protected function getBackendTaskMark();

    /**
     * @return bool
     * @throws LogicException
     * @deprecated 未查到有调用
     */
    public function isSetZoneTable()
    {
        \App\Helper::deprecatedLog('ShippingOrder::isSetZoneTable');
        $channel = $this->getShippingChannel();
        return $channel->isSetZoneTable();
    }

    /**
     * @return bool
     * @throws LogicException
     * @deprecated 未查到有调用
     */
    public function isSetPriceTable()
    {
        \App\Helper::deprecatedLog('ShippingOrder::isSetPriceTable');
        $channel = $this->getShippingChannel();
        return $channel->isSetPriceTable();
    }

    /**
     * get shipping channel api
     *
     * @return Services\Logistics\Carrier
     */
    public function getChannelApi()
    {
        if (!is_null($this->api)) {
            return $this->api;
        } else {
            $channel = $this->getShippingChannel();
            $this->api = $channel->getApiClassInstance($this);
            return $this->api;
        }
    }

    public function references()
    {
        return [$this->ref_no,];
    }

    public function getWeight()
    {
        return $this->weight;
    }

    public function getLength()
    {
        return $this->length;
    }

    public function getWidth()
    {
        return $this->width;
    }

    public function getHeight()
    {
        return $this->height;
    }

    public function getActualWeight()
    {
        return $this->actual_weight;
    }

    public function totalVolume()
    {
        return $this->total_volume;
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->orderId = self::calcOrderId($model->user_id);
        });
    }

    // 根据 orderType 判断是大宗还是小包订单
    public static function getModelByType($orderType): string
    {
        if ($orderType == self::TYPE_OUTBOUND_ORDER) {
            return OutboundOrder::class;
        } elseif (
            in_array($orderType, [
            self::TYPE_CUSTOMER_LABEL,
            self::TYPE_BILL_TO_THIRD,
            self::TYPE_VC,
            self::TYPE_TRANSFER,
            ])
        ) {
            return BulkOutboundOrder::class;
        } else {
            throw new LogicException('Invalid order type');
        }
    }

    /**
     * 是否小包订单
     */
    public function isSmallOrder()
    {
        return $this->order_type == static::TYPE_OUTBOUND_ORDER;
    }

    public function isBulkOrder()
    {
        return in_array($this->order_type, [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
            static::TYPE_VC,
            static::TYPE_TRANSFER,
        ]);
    }

    /**
     * 历史订单：如果一个订单有多个box，其中有tracking不相同的box。
     * 对于这种订单就不能够扫描发货，保留在订单列表中发货和确认发货的按钮，告诉host按以前的操作来发货。
     * @param mixed $boxes
     * @return bool
     */
    public function scanTypeButIgnore($boxes = null)
    {
        $ret = false;
        if (
            in_array($this->order_type, static::typesForScan())
            && $this->state === static::STATE_WAITING_FOR_SHIP
        ) {
            $trackings = [];
            $hasNull = 0;
            if (is_null($boxes)) {
                $boxes = $this->boxes;
            }
            foreach ($boxes as $box) {
                if (!is_null($box->tracking_no)) {
                    $trackings[$box->tracking_no] = 1;
                } else {
                    $hasNull = 1;
                }
            }
            if ((count($trackings) + $hasNull) > 1) {
                $ret = true;
            }
        }
        return $ret;
    }
}
