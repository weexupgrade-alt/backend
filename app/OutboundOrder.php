<?php

namespace App;

use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Interfaces\PrintAble;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Models\OrderLogistics;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Observers\ValidationTrackingObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\IChargeable;
use App\Services\ERP\MaBangService;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\GeneralParameterValidation\GeneralParameterValidationTrait;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Lock\LockDefine;
use App\Services\Lock\SimpleRoughLock;
use App\Services\UserPanel\UserPanelService;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\OrderMaterial;
use App\Traits\StateMachine;
use Carbon\Carbon;
use DNS1D;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use OwenIt\Auditing\Contracts\Auditable;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Services\BackendTask\BTaskRobotOrderJobCancel;
use Illuminate\Contracts\Container\BindingResolutionException;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;

/**
 * App\OutboundOrder
 * @property int $id
 * @property bool|null $stock_sufficiency
 * @property mixed|null $dhl_packing_is_closeout
 * @property mixed|null $dhl_packing_id
 * @property mixed|null $dhl_packing_request_id
 * @property string $sufficiency
 * @property \App\Warehouse $warehouse
 * @protected int $item_count
 * @package App
 */
class OutboundOrder extends ShippingOrder implements PrintAble, Auditable, IChargeable
{
    use SoftDeletes;
    use StateMachine;
    use AssignWarehouse;
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use CurrencyStorage;
    use OrderMaterial;

    private $chargeManager = null;
    public $chargeOrderType = null;
    public $transferCount = 0;
    private $backendTaskMark = null;
    private $backendTaskMarkLoaded = null;

    const STATE_DRAFT = 'draft';
    const STATE_UNCHARGED = 'uncharged';
    const STATE_CHARGING = 'charging';
    const STATE_FINISHED = 'finished';

    public const TYPE_DIRECT_ORDER = 'direct_order';
    public const TYPE_OUTBOUND_ORDER = 'outbound_order';
    public const TYPE_RETURN_ORDER = 'return_order';

    public const PACKAGE_TYPE_CUSTOM = 'custom'; //添加包材（仓库自选）
    public const PACKAGE_TYPE_PLASTIC = 'plastic'; //添加塑料袋（仓库自选）
    public const PACKAGE_TYPE_BUBBLE = 'bubble'; //添加气泡袋（仓库自选）
    public const PACKAGE_TYPE_BOX = 'box'; //添加纸箱（仓库自选）
    public const PACKAGE_TYPE_NULL = null; // 不添加包材

    public const SORT_AREA_RACK     = 'rack';
    public const SORT_AREA_STACK    = 'stack';
    public const SORT_AREA_MIX      = 'mix';

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id'                => '小包出库单',
        'trackingNo'        => 'trackingNo',
        'length'            => '长',
        'width'             => '宽',
        'height'            => '高',
        'unit'              => '尺寸单位',
        'dimensionImageSrc' => '尺寸照片',
        'parcelImageSrc'    => '包裹照片',
    ];

    protected $table = 'outbound_orders';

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
        'sku_info',
        'is_package',
        'is_imported',
        'erp_order_id',
        'erp_name',
        'warehouse_id',
        'user_id',
        'delivery_info',
        'delivered_time',
        'arrived_shipping_time',
        'shopify_order_id',
        'order_type',
        'state',
        'remark',
        'sort_area',
        'dimension_info',
    ];

    protected $casts = [
        'label_response' => 'json',
        'meta' => 'json',
        'additional_charges' => 'json',
        'price_table' => 'json',
        'charged_meta' => 'json',
        'shipping_channel_meta' => 'json',
        'dimension_info' => 'json',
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
                'options' =>  [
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
        ];
    }
    public const CONFIRM_IN_HTTP = 'http';
    public const CONFIRM_IN_BTASK = 'btask';

    // 这个变量记录在哪里确认的订单，以便决定何种方式执行 accounting_inventory 事件
    private $confirmIn = self::CONFIRM_IN_HTTP;

    public function setConfirmIn($value)
    {
        $this->confirmIn = $value;
    }

    public static function tryResetOrderModel(Builder $query, $id)
    {
        $row = \DB::table('outbound_orders')->where('id', $id)->first();

        if ($row && $row->order_type == 'direct_order') {
            $query->setModel((new DirectOrder()));
        }
    }

    public static function canDeleteStates()
    {
        return [
            static::STATE_DRAFT,
            static::STATE_WAITING_FOR_SORT,
            static::STATE_SORTING,
        ];
    }

    public static function adminCanDeleteStates()
    {
        $r = static::canDeleteStates();
        $r[] = static::STATE_SORTED;
        return $r;
    }


    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
            static::STATE_CONFIRMING, // 确认中
            static::STATE_ACCOUNTING_INVENTORY, //核算库存中
            static::STATE_WAITING_FOR_SORT, //等待分拣
            static::STATE_SORTING, // 分拣中
            static::STATE_SORTED, // 分拣完成
            static::STATE_UNCHARGED, //未扣费
            static::STATE_CHARGING, // 扣费中
            static::STATE_FINISHED, //订单完成
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMING,
                'before' => function () {
                    $this->beforeConfirm();
                },
                'after' => function () {
                    $this->afterConfirm();
                }
            ],
            [
                'name' => 'confirming',
                'from' => static::STATE_CONFIRMING,
                'to' => static::STATE_ACCOUNTING_INVENTORY,
                'before' => function () {
                },
                'after' => function () {
                    $this->notifyShopify(); //notify shopify
                    $this->performWarehouseHandleItems();
                    // 如果是在 btask 中确认，直接执行 accounting_inventory 事件
                    // 而如果不在btask中，触发 $this->fireConfirmedEvent()， 交给 inventory 队列锁库存
                    // https://github.com/zipto/backend-app/issues/1967
                    if ($this->confirmIn == self::CONFIRM_IN_BTASK) {
                        Cache::lock(LockDefine::invOrderChecking($this->id), 50)->get(function () {
                            \DB::transaction(function () {
                                $this->runEvent('accounting_inventory');
                            });
                        });
                    } else {
                        $this->fireConfirmedEvent();
                    }
                },
            ],
            [
                'name' => 'cancel_confirming',
                'from' => static::STATE_CONFIRMING,
                'to' => static::STATE_DRAFT,
                'before' => function () {
                    $this->cancelConfirm();
                    $this->cancelBackLog();
                },
                'after' => function () {
                    $this->clearDhlCn22();
                    $this->voidLabel();
                },
            ],
            [
                'name' => 'accounting_inventory',
                'from' => static::STATE_ACCOUNTING_INVENTORY,
                'to' => static::STATE_WAITING_FOR_SORT,
                'before' => function () {
                    $this->tryLockStockSufficiency();
                },
                'after' => function () {
                    \DB::transaction(function () {
                        $this->tryLockItems();
                    });
                },
            ],
            [
                'name' => 'cancel_confirm',
                'from' => [static::STATE_WAITING_FOR_SORT, static::STATE_ACCOUNTING_INVENTORY],
                'to' => static::STATE_DRAFT,
                'before' => function () {
                    $this->cancelConfirm();
                    $this->cancelBackLog();
                },
                'after' => function () {
                    $this->clearDhlCn22();
                    $this->voidLabel();
                    $this->freeStockSufficiency();
                },
            ],
            [
                'name' => 'sort',
                'from' => static::STATE_WAITING_FOR_SORT,
                'to' => static::STATE_SORTING,
                'before' => function () {
                    $this->startSort();
                },
            ],
            [
                'name' => 'cancel_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_WAITING_FOR_SORT,
                'before' => function () {
                    $this->cancelSort();
                },
            ],
            [
                'name' => 'finish_sort',
                'from' => static::STATE_SORTING,
                'to' => static::STATE_SORTED,
                'before' => function () {
                    $this->finishSort();
                },
            ],
            [
                //检查完成 进入到未扣费状态
                'name' => 'check_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
                'before' => function () {
                    $this->checkFinish();
                },
            ],
            [
                'name' => 'check_revert',
                'from' => static::STATE_UNCHARGED,
                'to' => static::STATE_SORTED,
                'after' => function () {
                    $this->checkRevert();
                },
            ],
            [
                'name' => 'deduce_failed',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
            ],
            [
                'name' => 'deduce_success',
                'from' => [
                    static::STATE_SORTED,
                    static::STATE_UNCHARGED,
                    static::STATE_CHARGING,
                ],
                'to' => static::STATE_FINISHED,
                'after' => function () {
                    // 保存价格表
                    $this->savePriceTable();
                    // 扣减库存
                    $this->deduceInventory();
                    // 计算是否要覆盖实重
                    $this->calCommodityWeight();
                    // 标记关联的机器人任务已出库
                    $this->markRobotOrderJobTasks();
                },
            ],
            [
                'name' => 'run_charge',
                'from' => [static::STATE_SORTED, static::STATE_UNCHARGED],
                'to' => static::STATE_CHARGING,
            ],
            [
                'name' => 'revert_charge',
                'from' => [static::STATE_CHARGING, static::STATE_SORTED],
                'to' => static::STATE_UNCHARGED,
            ],
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    public function userStatements()
    {
        return $this->hasMany(UserStatement::class, 'orderable');
    }


    /**
     * 物流状态
     */
    public function logistics()
    {
        $this->morphMany(OrderLogistics::class, 'order');
    }

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }

    /**
     * 统计订单下商品数量
     * @return int
     */
    public function getItemCount()
    {
        return $this->items->sum('count');
    }

    public function profit()
    {
        return $this->morphOne(UserManagerProfit::class, 'orderable');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function changedErrorOrder($error)
    {
        if ($this->erp_name == User::ERP_MABANG) {
            $mabangService = new MaBangService();
            $items = [];
            $row['orderId'] = $this->erp_order_id;
            $row['errorMessage'] = trim($error);
            $items[] = $row;

            $mabangService->changedErrorOrder($this->user, $items);
        }
    }

    public function translationOrderInfo()
    {
        if ($this->erp_name == User::ERP_MABANG) {
            $mabangService = new MaBangService();
            $items = [
                [
                    'orderId' => $this->erp_order_id,
                    'trackNumber' => $this->tracking_no,
                    'orderWeight' => round($this->actual_weight, 2),
                    'shippingCost' => sprintf('%.2f', $this->moneyExchange()),
                    'isDeliverGoods' => 1,
                ],
            ];
            $mabangService->translationOrderInfo($this->user, $items);
        }
    }

    public function notifyShopify()
    {
        try {
            if (isset($this->shopify_order_id)) {
                $shopifyClient = new \App\Services\ShopifyService($this->user);

                $shopifyClient->fulfillment($this->shopify_order_id);
            }
        } catch (\Exception $e) {
            \Log::error('notify shopify fail');
        }
    }

    public function moneyExchange()
    {
        if (\Redis::exists('exchange')) {
            $exchange = \Redis::get('exchange');
        } else {
            $url =
                'http://op.juhe.cn/onebox/exchange/currency?from=USD&to=CNY&key=39bd3aa059b39efa6b488183b42041b1';
            $res = file_get_contents($url);
            $res = json_decode($res);
            if ($res->error_code == 0) {
                $exchange = $res->result[0]->exchange;
                \Redis::set('exchange', $exchange);
            }
        }

        return sprintf('%.2f', $this->price_table['sum'] * $exchange);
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
            static::STATE_SORTED,
            static::STATE_UNCHARGED,
            static::STATE_FINISHED,
        ]);
    }

    public function canDelete()
    {
        return in_array($this->state, static::canDeleteStates()) && is_null($this->deleted_at);
    }

    public function adminCanDelete()
    {
        return in_array($this->state, static::adminCanDeleteStates()) && is_null($this->deleted_at);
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
        }
    }

    public function getActionsAttribute()
    {
        // view 查看
        // edit 修改
        // confirm 确认
        // cancel-confirm 撤为草稿
        // delete 删除
        // edit-tracking 补充物流信息
        // print 打印
        // edit-price 补充价格信息

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getShowStateAttribute()
    {
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->deleted_at) {
            return 'deleted';
        } elseif ($backendTaskMark['action'] === 'delete') {
            return 'deleting';
        }

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            if ($backendTaskMark['action'] === 'confirm') {
                return 'confirming';
            }
            return $this->state;
        }

        if ($this->isUserConfirmedState()) {
            return 'confirmed';
        } elseif ($backendTaskMark['action'] === 'confirm') {
            return 'confirming';
        }

        if ($this->isShowUserState()) {
            return $this->state;
        }

        return null;
    }

    //分拣ID
    public function getSortIndexAttribute()
    {
        $containers = $this->items->first()->commodity->warehouseStorage->pluck('container_id')->toArray();
        return implode(", ", $containers);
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

    protected function getBackendTaskMark($reload = false)
    {
        if (!isset($this->backendTaskMarkLoaded) || $reload) {
            $this->backendTaskMark = BackendTaskService::getJobMark(OutboundOrder::class, $this->id);
            $this->backendTaskMarkLoaded = true;
            if (empty($this->backendTaskMark)) {
                $this->backendTaskMark = [
                    'action' => null,
                ];
            }
        }
        return $this->backendTaskMark;
    }

    protected function getUserActions()
    {
        $actions = [];
        $channel = $this->getShippingChannel(true);
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->deleted_at || $backendTaskMark['action'] === 'delete') {
            return ['view'];
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirm') {
                $actions = array_merge($actions, ['edit', 'confirm']);
            }
        } elseif ($this->isUserConfirmedState() || in_array($this->state, [static::STATE_SORTED, static::STATE_UNCHARGED])) {
            $actions = ['view'];
            if ($channel && !$channel->isUSPS() && $this->state == static::STATE_WAITING_FOR_SORT) {
                $actions[] = 'cancel-confirm';
            }
        } else {
            return ['view'];
        }

        if ($this->canDelete()) {
            $actions[] = 'delete';
        }

        if ($this->isUserDefinedChannelOrder()) {
            $actions[] = 'edit-tracking';
        }

        if ($this->order_type == static::TYPE_DIRECT_ORDER) {
            $actions[] = 'print';
        }

        return $actions;
    }

    protected function getAdminActions()
    {
        $actions = [];
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->adminCanDelete() && $backendTaskMark['action'] !== 'delete') {
            $actions = array_merge($actions, ['view', 'delete']);
        } else {
            $actions[] = 'view';
        }

        if (!in_array($this->state, [static::STATE_ACCOUNTING_INVENTORY])) {
            if ($this->canEditOrderManually()) {
                if ($this->isUserDefinedChannelOrder()) {
                    $actions[] = 'edit-price';
                }
                $actions[] = 'edit-tracking';
            }
        }

        return $actions;
    }

    public function beforeConfirm()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        foreach ($this->items as $item) {
            Commodity::banByTransfer($item->commodity_id, $this->warehouse_id);
        }

        $this->validateOrderItems();
        $this->validateShippingChannel();
        $this->getLabel('confirm');

        if ($this->isShippingLabelRequired()) {
            if (!$this->tracking_no || !$this->label_image_url) {
                throw new LogicException('获取Tracking失败..');
            }
        }
        $this->confirm_at = Carbon::now();
    }

    public function afterConfirm()
    {
        \DB::transaction(function () {
            $this->runEvent('confirming');
        });
        // 不需要label的渠道无需打水印，将进入下一步确认状态
//        if (!$this->isShippingLabelRequired()) {
//            \DB::transaction(function () {
//                $this->runEvent('confirming');
//            });
//            Helper::WriteLog(
//                'kafka_outbound_label_watermark',
//                " order id : " . $this->getOrderId() . " confirm with no label"
//            );
//        }
    }

    /**
     * 获取Label
     * @param string $scene
     * @return bool
     */
    public function getLabel($scene = '')
    {
        parent::getLabel();
        // 改为每个 sku 都有货的情况下，对订单进行打水印
        // return $this->labelImageWatermarkByKafka($scene);
        return true;
    }

    /**
     * Label 图片打水印
     * @return bool
     */
    public function labelImageWatermarkByKafka($scene = '')
    {

        $originUrl = Helper::ossUrl($this->attributes['label_image_url']);
        if ($originUrl == '') {
            if ($this->isShippingLabelRequired()) {
                // 未发现label
                Helper::WriteLog(
                    'kafka_outbound_label_watermark',
                    "order id : " . $this->getOrderId() . " error  label_image_url is null "
                );
                throw new LogicException("确认失败，订单未发现label");
            }
            // 特殊渠道 无需获取label并打水印
            Helper::WriteLog(
                'kafka_outbound_label_watermark',
                " order id : " . $this->getOrderId() . " watermark skiped because label is not required "
            );
            return false;
        }

        // 如果已经打印过，使用 meta 中的 origin_label，即使用原始label
        // 怎么样是否打印过，未打印是这样： /label-of-images/2023/10/label-image-of-3197-O800002310100005，会包含 orderId
        if (!str_contains($originUrl, $this->orderId) && isset($this->meta['origin_label'])) {
            $originUrl = Helper::ossUrl($this->meta['origin_label']);
        } else {
            // 如果第一次打印，保存 label 原始图片到 meta
            $data = ['origin_label' => $this->attributes['label_image_url']];
            $this->meta = $this->meta ? array_merge($this->meta, $data) : $data;
            $this->save();
        }

        // 如果是已经打过了水印，那么再次打，不能添加 QueryString
        // 如果未打过水印，那么 label 地址是类似: /label-of-images/2023/10/label-image-of-3197-O800002310100005
        // 如果打过了水印，label 地址是类似：/label-of-pdfs/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf
        if (str_contains($originUrl, $this->orderId)) {
            $url = $originUrl . "?" . $this->labelCropParams();
        } else {
            $url = $originUrl;
        }

        $desc = $this->itemsToDescription();
        $shippingChannel = $this->getShippingChannel();
        $watermarkParams = $shippingChannel->getAttribute('label_watermark_params');
        $taskHash = hash('sha256', 'outboundorder_label_watermark_' . $url);
        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = 'OutboundOrderLabelWatermark';
        $message['apiType'] = 'pdf-watermark';
        $message['ids'] = $this->id;
        $message['orderId'] = $this->orderId;
        $message['scene'] = $scene;
        $message['fileUrls'] = [$url];

        $desc = str_replace("\r\n", "\n", $desc);
        $pos = $watermarkParams['g'] ?? 'sw';
        $message['watermark'] = [
            'type' => 'text',
            'text' => $desc,
            'x' => (int)($watermarkParams['x'] ?? 0),
            'y' => (int)($watermarkParams['y'] ?? 0),
            'pos' => [$pos],
            "size" => 8,
            "color" => "black",
            "lineHeight" => 8,
            "opacity" => 1 //透明度
        ];

        Helper::WriteLog(
            'kafka_outbound_label_watermark',
            "OrderId : " . $this->getOrderId() . " dispatched message to kafka :  " . json_encode($message)
        );

        OutboundOrderLabelWatermark::dispatch($message);
        OutboundOrderLabelWatermarkTimeout::dispatch($message);

        return true;
    }

    /**
     * label图片转pdf
     * @return bool
     */
    public function labelImageToPdfByKafka()
    {
        if ($this->isUserDefinedChannelOrder()) {
            Helper::WriteLog(
                'kafka_outbound_label_to_pdf',
                "skiped OrderId : " . $this->getOrderId() . " isUserDefinedChannelOrder  "
            );
            return false;
        }

        $url = $this->sort_image_url;

        if ($url == null) {
            Helper::WriteLog(
                'kafka_outbound_label_to_pdf',
                "skiped OrderId : " . $this->getOrderId() . " sort_image_url is null "
            );
            return false;
        }

        $taskHash = hash('sha256', 'outboundorder_label' . $url);

        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = 'OutboundOrderLabelImageToPdf';
        $message['apiType'] = 'image-convert';
        $message['ids'] = $this->id;
        $message['fileUrls'] = [$url];

        Helper::WriteLog(
            'kafka_outbound_label_to_pdf',
            "OrderId : " . $this->getOrderId() . " dispatched message to kafka :  " . json_encode($message)
        );

        OutboundOrderLabelImageToPdf::dispatch($message);
        return true;
    }

    public function validateOrderItems()
    {
        $commodityIds = collect($this->items)->pluck('commodity_id')->all();
        $skus = array_count_values($commodityIds);

        // 检查同订单内是否包含多个SKU
        $skuPerCount = collect($skus)->first(function ($value, $key) {
            return $value != 1;
        });

        if ($skuPerCount) {
            throw new LogicException('订单不可包含多个相同产品，请检查并删除多余产品');
        }

        $exists = collect($commodityIds)->every(function ($value, $key) {
            return Commodity::find($value);
        });
        if (!$exists) {
            throw new LogicException('订单存在未知的产品，请检查并修改');
        }
    }

    public function validateShippingChannel($throw = true, $scanParams = null)
    {
        $width =
            $scanParams && $scanParams['width']
                ? $scanParams['width']
                : $this->width;
        $length =
            $scanParams && $scanParams['length']
                ? $scanParams['length']
                : $this->length;
        $height =
            $scanParams && $scanParams['height']
                ? $scanParams['height']
                : $this->height;
        $weight =
            $scanParams && $scanParams['weight']
                ? $scanParams['weight']
                : $this->weight;

        if (is_null($this->shipping_channel_key)) {
            throw new LogicException(__('exceptions.shipping-channel-required'));
        }

        $shippingChannel = $this->getShippingChannel();

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            throw new LogicException($this->shipping_channel_key . '已禁用，请核对');
        }

        // 无偏远地区价格表且命中偏远地区邮编
        if ($shippingChannel->isRemoteZone($this->getCustomPostalCode())) {
            throw new LogicException('邮编' . $this->getCustomPostalCode() . '不在服务区域内');
        }

        Helper::WriteLog('zipto_charging', '[' . $this->id . '] ' . json_encode([$this->state, $this->orderId, "ItemsCount: {$this->items->count()}", $this->shipping_channel_key, $weight, $length, $width, $height]));
        $errors = $shippingChannel->available($weight, $length, $width, $height);
        Helper::WriteLog('zipto_charging', '[' . $this->id . '] ' . json_encode([$this->state, $this->orderId, $errors]));

        if ($throw && count($errors) > 0) {
            throw new LogicException(__('exceptions.shipping-channel-errors', ['shipping-channel-errors' => $this->shippingChannelErrorsToString($errors)]));
        } else {
            Log::info(json_encode($errors));

            return count($errors) > 0;
        }
    }

    public function shippingChannelErrorsToString($errors)
    {
        $res = '';
        foreach ($errors as $error) {
            $res .= "条件：{$error['attribute']}，要求: {$error['limit']}，实际：{$error['tester']} \n";
        }

        return $res;
    }
    /**
     * 撤销扫描
     */
    public function checkRevert()
    {
        // 扫描时间改为 null
        $this->scan_order_at = null;
        // 清空扫描时填写的实重实长实宽实高
        $this->actual_weight = null;
        $this->actual_length = null;
        $this->actual_width = null;
        $this->actual_height = null;
        $this->save();
    }

    // 完成扫描
    public function checkFinish(bool $isValidateShippingChannel = true)
    {
        $channel = ShippingChannel::get(
            $this->shipping_channel_key,
            $this->user_id,
            $this->warehouse_id
        );

        // $actualWeight = $this->actual_weight;
        // $weight = $this->itemsWeight();

        // 实际重量与数据一致 或 非可转换渠道，不转换
        // $actualWeight == $weight ||
        if (!$channel->canTransformPackage()) {
            return;
        }

        // 是否验证渠道，默认验证
        if ($isValidateShippingChannel) {
            // 如果当前渠道是大包，则转小包
            if ($channel->isPlusPackage()) {
                $this->shipping_channel_key = $channel->transform2NormalPackage();
                $channel = ShippingChannel::get(
                    $this->shipping_channel_key,
                    $this->user_id,
                    $this->warehouse_id
                );
            }

            // 试试小包渠道是否符合要求
            $errors = $this->validateShippingChannel(false);

            // 小包渠道不符合要求，转回大包
            if ($errors) {
                $this->shipping_channel_key = $channel->transform2PlusPackage();
            }
        }

        $this->save();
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
        $priceTable = $this->priceTable;

        if (!isset($priceTable['sum'])) {
            throw new LogicException('订单无法计算价格');
        }

        if (!isset($priceTable['items']) || count($priceTable['items']) <= 0) {
            throw new LogicException('费用信息不能为空');
        }

        if ($this->state == static::STATE_CHARGING) {
            throw new LogicException('订单扣费中，无法重复扣费');
        }

        if (!$this->canRunEvent('run_charge')) {
            throw new LogicException('订单不是已分拣或未扣费状态, 无法扣费..');
        }

        // 扣费中状态
        $this->runEvent('run_charge');
        // 分发到待扣费队列
        Jobs\ChargeJob::dispatch($this)->onQueue('charge');
    }

    // IChargeable implements
    public function revertCharge($errorMessage)
    {
        $this->charged_error = $errorMessage;
        $this->charged_failed_at = Carbon::now();
        $this->save();

        $this->runEvent('revert_charge');
    }

    // IChargeable implements
    public function runCharge()
    {
        Helper::WriteLog('charging_queue', '[runCharge] OrderId: ' . $this->orderId);

        \DB::transaction(function () {
            if (!isset($this->priceTable['sum'])) {
                throw new LogicException('订单无法计算价格');
            }

            if (!isset($this->priceTable['items']) or count($this->priceTable['items']) <= 0) {
                throw new LogicException('费用信息不能为空');
            }

            if (!$this->canRunEvent('deduce_success')) {
                throw new LogicException('订单不是已分拣或未扣费状态, 无法扣费...');
            }

            // 保存计费价目明细、保存PriceTable、减库存
            $this->runEvent('deduce_success');

            // 计费以及扣费
            $chargeManager = $this->getChargeManager();
            $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id,]);
            $chargeManager->doCharge();

            // 保存计费属性
            $meta = $chargeManager->meta();
            if (isset($meta['charged_meta'])) {
                $this->saveChargedMeta($meta['charged_meta']);
            }

            // 推荐奖励
            $this->user->sendRecommendRewardIfNeeded();
        });
    }

    //扣减库存
    public function deduceInventory()
    {
        $this->items->each(function ($item) {
            $manager = $item->getInventoryManager(
                InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
            );
            $manager->setExternalData(['warehouse_id' => $this->warehouse_id]);
            $manager->setMeta('出库单单号：' . $this->orderId);
            $manager->doInventory();
        });
        $this->stock_sufficiency = null;
        $this->save();
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function chargeItems()
    {
        if ('PAC_SS' == $this->shipping_channel_key && !$this->getRawOriginal('price_table')) {
            return [];
        }
        return $this->getChargeManager()->chargeItemsSelected();
    }

    public function supportOrderType($orderType)
    {
        return in_array($orderType, [
            static::TYPE_OUTBOUND_ORDER,
            static::TYPE_DIRECT_ORDER,
            static::TYPE_RETURN_ORDER,
        ]);
    }

    public function getChargeOrderType()
    {
        if (!$this->chargeOrderType) {
            $this->chargeOrderType = $this->order_type ?? static::TYPE_OUTBOUND_ORDER;
        }

        return $this->chargeOrderType;
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $orderType = $this->getChargeOrderType();

            if (!$this->supportOrderType($orderType)) {
                throw new LogicException('不支持扣费的订单类型');
            }

            $this->chargeManager = $this->chargeItemsMap()[$orderType];
        }

        return $this->chargeManager;
    }

    // IChargeable implements
    // getOrderId在 ShippingOrder 中继承
    protected function chargeItemsMap()
    {
        return [
            static::TYPE_DIRECT_ORDER => new Services\Charge\Manager\DirectOrderManager($this),
            static::TYPE_OUTBOUND_ORDER => new Services\Charge\Manager\OutboundOrderManager($this),
            static::TYPE_RETURN_ORDER => new Services\Charge\Manager\ReturnOrderClaimManager($this),
        ];
    }

    //重新称重
    public function calCommodityWeight()
    {
        //判断订单是否是单一SKU单件货物, 及数量是1
        $items = $this->items;
        if (count($items) != 1 || $items->first()->count != 1) {
            return;
        }
        $orderItem = $items->first();

        $actual_weight = $this->actual_weight;

        $weight = $actual_weight > $this->weight ? $actual_weight : $this->weight;
        $commodity = $orderItem->commodity;

        if (abs($weight - $commodity->weight) / $commodity->weight > 0.3) { // 更新重量只能浮动在 30% 以内
            return;
        }
        if ($weight > $commodity->weight) { //更新重量
            $commodity->weight = $weight;
            $commodity->save();
        }
    }

    public function isBillThirdParty()
    {
        // FBA或Other 且订单来自2号或3号仓库
        if (($this->order_type == static::TYPE_OUTBOUND_ORDER) && in_array($this->warehouse_id, [2, 3]) && $this->isUPSGrdChannelOrder()) {
            return true;
        }

        return false;
    }

    // 确认出库单撤回草稿，清空DHL与CN22特殊字段
    public function clearDhlCn22()
    {
        $this->dhl_packing_is_closeout = null;
        $this->dhl_packing_id = null;
        $this->dhl_packing_request_id = null;
        $this->save();
    }

    public function voidLabel()
    {
        $api = $this->getChannelApi();
        $api->voidShipping();
        $this->tracking_no = null;
        $this->label_image_url = null;
        if ($this->shipTo) {
            $this->shipTo->is_residence = 0;
            $this->shipTo->save();
        }
        if (isset($this->meta['origin_label'])) {
            $meta = $this->meta;
            unset($meta['origin_label']);
            $this->meta = $meta;
        }
        $this->save();
    }

    public function deduceMessage()
    {
        return '出库订单' . $this->orderId . '扣费';
    }

    public function getLabelImageUrlAttribute()
    {
        $imageUrl = parent::getLabelImageUrlAttribute();

        if (!is_null($imageUrl) && str_contains($imageUrl, 'label-of-pdfs')) {
            $res = explode('?', $imageUrl);
            return $res[0];
        }

        if ($this->isUserDefinedChannelOrder()) {
            return $imageUrl;
        }

        if ($this->returnOrderIDLabel()) {
            return $this->orderIdImageUrl();
        }

        if (is_null($imageUrl)) {
            return null;
        }

        //TODO Kafka异步处理
        $labelImage = $imageUrl . $this->labelParams();
        $labelImage = Helper::ossWaterMark($labelImage);

        if ($this->needBarCodeOnLabel()) {
            $labelImage = $this->addBarCodeToImage($labelImage);
        }

        return $labelImage;
    }

    public function getCn22FormUrlAttribute()
    {
        if (isset($this->attributes['cn22_form_url'])) {
            return Helper::ossUrl($this->attributes['cn22_form_url']);
        }
        return null;
    }

    public function getSortImageUrlAttribute()
    {
        if ($this->isUserDefinedChannelOrder()) {
            $url = $this->sortImageUrl() . '?x-oss-process=image' . $this->labelParams();

            return str_replace('|', '?', $url);
        } else {
            return $this->label_image_url;
        }
    }

    /**
     * 包含CN22Form的分拣单.
     */
    public function getSortImageUrlsAttribute()
    {
        $images = [];
        if ($sortImageUrl = $this->sort_image_url) {
            $images[] = $sortImageUrl;
        }

        if ($cn22FromUrl = $this->cn22_form_url) {
            $images[] = $cn22FromUrl;
        }

        return $images;
    }

    public function addBarCodeToImage($imageUrl)
    {
        $sign = md5($imageUrl);
        $fileKey = 'sort-image-of' . $sign . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        $url = '/' . $fileKey . '.png';

        if (file_exists($filePath)) {
            return $url;
        }

        try {
            $image = imagecreatefromjpeg($imageUrl);
            $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C128B', 2, 200);
            $barCodeImage = imagecreatefrompng($barCodePath);
            imagecopy($image, $barCodeImage, 50, 250, 0, 0, imagesx($barCodeImage), imagesy($barCodeImage));
            $text_color = imagecolorallocate($image, 0, 0, 0);
            imagettftext($image, 25, 0, 80, imagesy($barCodeImage) + 300, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $this->orderId);
            imagepng($image, $filePath);
            imagedestroy($image);
        } catch (\Exception $e) {
            \Log::info($this->id . ' -> ' . $e->getMessage());

            return null;
        }

        return $url;
    }

    // 使用订单ID生成条码
    public function orderIdImageUrl()
    {
        $image = imagecreate(600, 300);
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C128B', 2, 200);
        $barCodeImage = imagecreatefrompng($barCodePath);
        imagecopy($image, $barCodeImage, 10, 10, 0, 0, imagesx($barCodeImage), imagesy($barCodeImage));

        imagettftext($image, 25, 0, 160, imagesy($barCodeImage) + 45, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $this->orderId);
        imagettftext($image, 25, 0, 190, imagesy($barCodeImage) + 85, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), 'made in China');
        $fileKey = 'order-id-image-of' . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);

        $data = file_get_contents($filePath);
        $base64 = 'data:image/png;base64,' . base64_encode($data);

        imagedestroy($image);
        @unlink($filePath);

        return $base64;
    }

    /**
     * 分拣单的地址
     *
     * 分拣单用于分拣时打印标签 除自定义渠道之外的订单，都是Label
     * 自定义渠道订单的分拣单 为系统生成图片
     */
    public function sortImageUrl()
    {
        $image = imagecreate(1200, 1800);
        imagecolorallocate($image, 255, 255, 255);
        $text_color = imagecolorallocate($image, 0, 0, 0);

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C128B', 2, 200);
        $barCodeImage = imagecreatefrompng($barCodePath);
        imagecopy($image, $barCodeImage, 10, 10, 0, 0, imagesx($barCodeImage), imagesy($barCodeImage));

        imagettftext($image, 25, 0, 80, imagesy($barCodeImage) + 50, $text_color, storage_path('/fonts/SourceSansPro-Regular.ttf'), $this->orderId);
        $fileKey = 'sort-image-of-' . rand(1000, 9999) . '-' . $this->orderId;
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);
        imagedestroy($image);

        $year = date('Y');
        $month = date('m');
        $fileKey = "sort-images/{$year}/{$month}/sort-image-of-" . rand(1000, 9999) . '-' . $this->orderId;
        Helper::uploadOss($filePath, $fileKey);

        //清理临时文件
        Helper::writeLog('rm_sort_image', $filePath);
        @unlink($filePath);

        $this->label_image_url = $fileKey;

        return $this->label_image_url;
    }

    /**
     * Label URL参数.
     *
     * @return string
     */
    public function labelParams()
    {
        $desc = $this->itemsToDescription();

        $descB64 = str_replace('==', '', str_replace('/', '_', str_replace('+', '-', base64_encode($desc))));

        $watermarkParams = $this->getShippingChannel()->labelWaterMarkQueryParams();

        return '/watermark,text_' . $descB64 . $watermarkParams . '&fontsize=36';
    }

    /**
     * Label上写字函数.
     *
     * @param string $itemTarget
     *
     * @return string
     */
    public function itemsToDescription($itemTarget = '')
    {
        $firstLine = [];
        $secondLine = [];
        $thirdLine = [];

        $warehouse = Warehouse::find($this->warehouse_id);
        $warehouseCode = $warehouse ? $warehouse->state : 'IL';
        $hasPackage = $this->is_package ? ' ' . $this->getPackageTypeWatermark() : '';
        $firstLine[] = $warehouseCode . $hasPackage . "\r\n";

        foreach ($this->items as $item) {
            $commodity = $item->commodity;
            if (!$commodity) {
                continue;
            }

            $firstLine[] = "{$commodity->barCode} * {$item->count}  ";
            $secondLine[] = "{$commodity->SKU} * {$item->count}  ";
            $thirdLine[] = $item->getLabelContainers();
        }

        if (isset($this->sku_info) && $this->sku_info) {
            $firstLine[] = $this->sku_info;
        }

        if ($itemTarget === 'barCode') {
            return join(';', $firstLine);
        } elseif ($itemTarget === 'SKU') {
            return join(';', $secondLine);
        } elseif ($itemTarget === 'inventory') {
            return join(';', $thirdLine);
        }

        return join('', $firstLine) .
            "\r\n" .
            join('', $secondLine) .
            "\r\n" .
            join('; ', $thirdLine);
    }

    /**
     * 订单要打印的Label M5渠道包含CN22Form.
     */
    public function printLabelImages()
    {
        $images = [];

        if ($this->label_image_url) {
            $images[] = $this->label_image_url;
        }

        if ($this->cn22_form_url) {
            $images[] = $this->cn22_form_url;
        }

        return $images;
    }

    public function fromAddress()
    {
        return OrderAddress::warehouse($this->user, $this->warehouse_id);
    }

    public function changeShippingChannel($newChannel)
    {
        \DB::transaction(function () use ($newChannel) {

            if ($newChannel == $this->shipping_channel_key) {
                throw new LogicException('新渠道和旧渠道一致');
            }

            $beforePrice = $this->price_table;

            $this->shipping_channel_key = $newChannel;

            // 除去草稿状态之外的订单 变更时要获取新渠道的Label
            if (!$this->isState(static::STATE_DRAFT)) {
                // 把住宅地址标记置为0
                if ($this->shipTo) {
                    $this->shipTo->is_residence = 0;
                    $this->shipTo->save();
                }
                $this->getLabel('change-channel');
                $this->labelImageWatermarkByKafka('change-channel');
            }

            //如果订单是已扣费的状态 需要补扣订单费用
            if ($this->isState(static::STATE_FINISHED)) {
                $newPrice = $this->getPriceTable();
                if (isset($newPrice['error'])) {
                    throw new LogicException(__('exceptions.invalid-shipping-price', ['price' => $newPrice['error']]));
                }

                $this->savePriceTable();
                // TODO 这种费用调整不太好改 待优化
                $this->getChargeManager()->syncChargeDetails();

                $priceDifference = $newPrice['sum'] - $beforePrice['sum'];

                $warehouse = Warehouse::query()->findOrFail($this->warehouse_id);
                // 新渠道费用更高，补扣
                if ($priceDifference > 0) {
                    $this->user->deduceBalance(
                        $this->warehouse_id,
                        UserPanelService::CHARGE_MODE_MUTI,
                        $this->chargeDetails,
                        $priceDifference,
                        '订单变更渠道',
                        $warehouse->currency,
                        $this->orderId,
                        $this->tracking_no
                    );
                }

                // 新渠道费用更低，返还
                if ($priceDifference < 0) {
                    $this->user->addBalance(
                        -$priceDifference,
                        '订单变更渠道',
                        $warehouse->currency,
                        false,
                        $this->orderId
                    );
                }
            }


            $this->save();
        });
    }

    public function getWeightAttribute()
    {
        if ($this->actual_weight) {
            return $this->actual_weight;
        }

        return parent::getWeightAttribute();
    }


    public function getWidthAttribute()
    {
        if ($this->actual_width) {
            return $this->actual_width;
        }

        return parent::getWidthAttribute();
    }

    public function getLengthAttribute()
    {
        if ($this->actual_length) {
            return $this->actual_length;
        }

        return parent::getLengthAttribute();
    }

    public function getHeightAttribute()
    {
        if ($this->actual_height) {
            return $this->actual_height;
        }

        return parent::getHeightAttribute();
    }

    public function requestRefund()
    {
        if (is_null($this->tracking_no)) {
            return false;
        }

        $api = $this->getChannelApi();
        $response = $api->voidShipping();

        return $response;
    }

    public function shipFromAddress()
    {
        return (object)$this->fromAddress();
    }

    public function shipToAddress()
    {
        return $this->shipTo;
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function getCustomPostalCode()
    {
        return $this->shipToAddress()->postal_code;
    }

    public function getCustomCountryCode()
    {
        return $this->shipToAddress()->country;
    }

    public static function getOrderIdPrefix()
    {
        return 'O';
    }

    public function printBarCode()
    {
        return $this->orderId;
    }

    public function printLine1()
    {
        return $this->orderId;
    }

    public function printLine2()
    {
        return $this->sku_info;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.outbound-orders.full-access',
            $currentWarehouse
        );
    }

    public function performWarehouseHandleItems()
    {
        WarehouseHandleItem::createWarehouseHandleItem(
            $this->user_id,
            User::class,
            $this->warehouse_id,
            'outbound-orders'
        );
        foreach ($this->items as $item) {
            WarehouseHandleItem::createWarehouseHandleItem(
                $item->commodity_id,
                Commodity::class,
                $this->warehouse_id,
                'outbound-orders'
            );
        }
    }

    public static function getDHLOrdersWithoutManifests()
    {
        $dhlChannels = array_keys(config('shipping.channel_us_dhl'));

        $orders = OutboundOrder::with('shipTo')
            // ->where(function ($query) {
            //     return $query->where('order_type', static::TYPE_DIRECT_ORDER)
            //         ->orWhere(function ($q) {
            //             $q->where('order_type', static::TYPE_OUTBOUND_ORDER)
            //                 ->where('state', static::STATE_FINISHED);
            //         });
            // })
            ->whereNotNull('tracking_no')
            ->whereNotNull('dhl_packing_id')
            ->where('is_imported', false)
            ->where('dhl_packing_is_closeout', false)
            ->whereIn('shipping_channel_key', $dhlChannels)
//            ->orderBy('id', 'asc')
            ->take(3000)
            ->get();

        $domesticOrders = $orders->filter(function ($order) {
            return $order->shipTo->country == 'US';
        });

        $internationalOrders = $orders->filter(function ($order) {
            return $order->shipTo->country != 'US';
        });

        return [
            'domesticOrders' => $domesticOrders,
            'internationalOrders' => $internationalOrders,
            'totalCount' => $orders->count(),
        ];
    }

    public static function getOSMOrdersWithoutManifests()
    {
        $osmChannels = array_merge(
            array_keys(config('shipping.channel_us_osm')),
            array_keys(config('shipping.channel_us_exp'))
        );
        $states = [
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_FINISHED,
        ];

        $orders = OutboundOrder::with('warehouse')
            ->where('is_imported', false)
            ->where('osm_packing_is_closeout', false)
            ->whereIn('state', $states)
            ->whereIn('shipping_channel_key', $osmChannels)
            ->get();

        return [
            'osmOrders' => $orders,
            'totalCount' => $orders->count(),
        ];
    }

    /**
     * @return $this
     * @throws LogicException
     */
    public function appendShowAttribute()
    {
        $this->isUserDefinedChannelOrder = $this->isUserDefinedChannelOrder();
        $this->hasScanOrderAt = $this->hasScanOrderAt();
        $this->trackUrl = $this->getTrackUrl();
        $this->shipping_channel_detail = $this->getShippingChannel();
        $this->label = null;
        if ($this->label_image_url) {
            $this->label = str_contains($this->label_image_url, 'label-of-pdfs') || $this->isUserDefinedChannelOrder() ? $this->getLabelImageUrlAttribute() :
                route('images-to-pdf', ['image-urls' => $this->printLabelImages()]);
        }
        foreach ($this->items as &$item) {
            $item->commodity->totalCountByWarehouse = $item->commodity->totalCountByWarehouse($this->warehouse_id);
            $item->otherSortingCount = $item->otherSortingCount();
        }
        unset($item);
        $this->makeHidden(['price_table', 'label_image_url']);
        return $this;
    }


    /**
     * 用于获得分拣时 sku 的库存信息：
     */
    public function getSortDetail()
    {
        $skuStatus = []; //sku 的库存状态统计
        /** @phpstan-ignore-next-line */
        $this->items = $this->items->map(function ($item) use (&$skuStatus) {
            $item['area'] = $item->commodity->getOutboundArea($this->warehouse_id);
            if ($this->stock_sufficiency === false) {
                // 计算一下，如果 sorting_count + 当前需要数量 > 库存数量，那么就是缺货； 不然就显示为有货;
                // https://github.com/zipto/backend-app/issues/2426#issuecomment-2025239131
                $totalCount = $item->commodity->totalCountByWarehouse($this->warehouse_id);
                $sortingCount = $item->commodity->sortingCountByWarehouse($this->warehouse_id);
                $item['status'] = $totalCount < $sortingCount  + $item->count ? OrderItem::SKU_INSUFFINCIENCY : OrderItem::SKU_SUFFINCIENCY;
            } else {
                $item['status'] = $item['lock_status'] ? $item['lock_status'] : OrderItem::SKU_INSUFFINCIENCY;
            }
            $skuStatus[$item['status']] = $item['status'];
            $transferTask = WarehouseStorageTask::where([
                'source_id' => $this->id,
                'commodity_id' => $item->commodity->id,
            ])->latest()->first();
            $item['transfer_status'] = $transferTask && $transferTask->count > 0 ? $transferTask->status : null;
            return $item;
        });

        if ($this->stock_sufficiency === false) {
            // 如果订单本身为缺货，则不用考虑具体sku，直接为缺货
            $this->sufficiency = OrderItem::SKU_INSUFFINCIENCY;
        } elseif (isset($skuStatus[OrderItem::SKU_CONTAINER_INSUFFINCIENCY])) {
            // 如果有 sku 储位容量不足，则订单状态置为储位容量不足
            $this->sufficiency = OrderItem::SKU_CONTAINER_INSUFFINCIENCY;
        } elseif (isset($skuStatus[OrderItem::SKU_WAIT_SUPPLY])) {
            // 如果有 sku 可补货，则状态置为可补货，其次才是缺货；都有货才为有货
            $this->sufficiency = OrderItem::SKU_WAIT_SUPPLY;
        } elseif (isset($skuStatus[OrderItem::SKU_INSUFFINCIENCY])) {
            $this->sufficiency = OrderItem::SKU_INSUFFINCIENCY;
        } else {
            $this->sufficiency = OrderItem::SKU_SUFFINCIENCY;
        }
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::creating(function (OutboundOrder $model) {
            if ($model->erp_name) {
                $order = OutboundOrder::where('erp_name', $model->erp_name)->where('erp_order_id', $model->erp_order_id)->first();
                if ($order) {
                    throw new LogicException("{$model->erp_name} ref_no {$model->erp_order_id} exists. corresponding zipto order id {$order->orderId}.");
                }
            }
        });

        self::created(function (OutboundOrder $model) {
        });

        self::updated(function (OutboundOrder $model) {
        });

        self::deleting(function (OutboundOrder $model) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
            // 作废订单 释放占用数量
            $model->freeStockSufficiency();
            $model->cancelBackLog();

            // 取消对应的机器人拣货作业
            $model->cancelRobotOrderJob();
        });

        // 恢复订单需要重新确定有货|无货状态，并尝试锁库存
        self::restored(function (OutboundOrder $order) {
            \DB::transaction(function () use ($order) {
                $order->tryLockStockSufficiency();
                $order->tryLockItems();
            });
        });

        self::saving(function (OutboundOrder $model) {
            // Note: 暂时不知道什么原因，更新时会尝试写入这两个不存在的字段，这里删掉
            unset($model['backendTaskMark']);
            unset($model['backendTaskMarkLoaded']);
        });

        self::deleted(function (OutboundOrder $model) {
            $model->requestRefund();
        });

        self::observe(UserDisableObserver::class);
    }


    /**
     * 1. 对于流通区发货的SKU，在确认时，就为其锁定库存(生成下架方案)
     * 2. 根据每个订单商品的发货区域标记订单的发货区域为：stack/密集区,rack/流通区,mix/混合区
     */
    public function tryLockItems()
    {
        Helper::writeLog('item_lock', 'into try lock item');
        // 1, 如果订单有某个 sku 总库存不足，也就是订单为缺货，则不生成下架方案
        if ($this->refresh()->stock_sufficiency !== true) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 为缺货，不生成下架方案");
            return;
        }

        \DB::transaction(function () {
            $areaRack = 0; // 流通区发货 SKU 数
            $areaStack = 0; // 密集区发货 SKU 数
            foreach ($this->items as $item) {
                if ($item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY) {
                    Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 库存已经标记充足，跳过");
                    continue;
                }
                if ($item->backlogs()->isNotEmpty()) {
                    Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 已经存在下架方案，跳过");
                    continue;
                }
                Helper::writeLog('item_lock', $item);
                // sku 为流通区发货的情况
                if ($item->commodity->getOutboundArea($this->warehouse_id) == Warehouse::AREA_RACK) {
                    Helper::writeLog('item_lock', 'sku 为流通区发货的情况');
                    $container = WarehousesStorage::where([
                        'warehouse_id' => $this->warehouse_id,
                        'commodity_id' => $item->commodity->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ])->first();
                    Helper::writeLog('item_lock', $container);
                    if (empty($container)) {
                        $message = "订单：{$this->orderId}, {$this->id} sku: {$item->commodity->barCode} 为流通区发货，未找到流通区储位";
                        Helper::writeLog('item_lock', $message);
                        throw new LogicException($message);
                    }

                    $countRackFree = $container->countFree(); // 流通区未锁定数量
                    Helper::writeLog('item_lock', $countRackFree);
                    $countStack = $item->commodity->totalCountByWarehouse($this->warehouse_id, Warehouse::AREA_STACK);
                    Helper::writeLog('item_lock', $countStack);

                    // 3. 如果该 sku 发货数量，大于流通区储位容量，则状态置为：超过储位上限
                    if ($container->maxcount < $item['count']) {
                        $item->lock_status = OrderItem::SKU_CONTAINER_INSUFFINCIENCY;
                        $item->save();
                        Helper::writeLog('item_lock', $item->lock_status);
                    } elseif ($countRackFree < $item['count'] && $countStack + $countRackFree >= $item['count']) {
                        // 4. 流通区未锁定库存不足，但是流通区+密集区满足需求，状态置为：等待补货
                        $item->lock_status = OrderItem::SKU_WAIT_SUPPLY;
                        $item->save();
                        Helper::writeLog('item_lock', $item->lock_status);
                    } else {
                        // 5. 逻辑走到这里，应当是库存充足，生成下架方案
                        $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
                        Helper::writeLog('item_lock', $item->lock_status);
                        $item->save();
                        $lock = Commodity::banByConcurrency($item->commodity->id, $this->warehouse_id, 'tryLockRack');
                        WarehousesStorageCommoditiesBacklog::generate(
                            $item->commodity->id,
                            $this->warehouse_id,
                            $item->count,
                            $this->id,
                            WarehousesStorageCommoditiesBacklog::SOURCE_ORDER
                        );
                        Commodity::releaseLock($lock, $item->commodity->id, 'tryLockRack');
                    }

                    // 统计发货区域
                    $areaRack++;
                } else {
                    // 走到这里是密集区发货，且订单整体来说是有货的情况，那么密集区是够发的，可以直接生成下架方案
                    $item->lock_status = OrderItem::SKU_SUFFINCIENCY;
                    Helper::writeLog('item_lock', $item->lock_status);
                    $item->save();
                    $lock = Commodity::banByConcurrency($item->commodity->id, $this->warehouse_id, 'tryLockStack');
                    WarehousesStorageCommoditiesBacklog::generate(
                        $item->commodity->id,
                        $this->warehouse_id,
                        $item->count,
                        $this->id,
                        WarehousesStorageCommoditiesBacklog::SOURCE_ORDER
                    );
                    Commodity::releaseLock($lock, $item->commodity->id, 'tryLockStack');

                    // 统计发货区域
                    $areaStack++;
                }
            }

            // 流通区拣货
            if (0 != $areaRack && 0 == $areaStack) {
                $this->sort_area = OutboundOrder::SORT_AREA_RACK;
            // 密集区拣货
            } elseif (0 != $areaStack && 0 == $areaRack) {
                $this->sort_area = OutboundOrder::SORT_AREA_STACK;
            // 混合拣货
            } elseif (0 != $areaRack && 0 != $areaStack) {
                $this->sort_area = OutboundOrder::SORT_AREA_MIX;
            }
            $this->save();
        });

        // 有可能出现一种情况，在进入这个函数前，订单是正常状态。但是在执行过程中，订单被作废了，会造成了订单作废但是下架方案未删除的情况
        // 所以下架方案生成后，再次判断订单是否被作废，如果是，则取消下架方案
        if ($this->refresh()->trashed()) {
            Helper::writeLog('item_lock', "订单：{$this->orderId}, {$this->id} 已经被删除，将取消下架方案");
            $this->cancelBackLog();
            return;
        }

        // 如果 所有 sku 都有货，则打水印
        try {
            $allSufficiency = $this->items->every(function ($item) {
                return $item->refresh()->lock_status == OrderItem::SKU_SUFFINCIENCY;
            });
            Helper::writeLog('item_lock', 'before call label image watermark');
            Helper::writeLog('item_lock', $allSufficiency);
            Helper::writeLog('item_lock', $this->state);
            if (
                $allSufficiency && in_array($this->state, [ //已分拣之前的状态，需要打水印
                    static::STATE_WAITING_FOR_SORT,
                    static::STATE_SORTING,
                    static::STATE_CONFIRMING,
                    static::STATE_ACCOUNTING_INVENTORY
                ])
            ) {
                $this->labelImageWatermarkByKafka();
            }
        } catch (LogicException $e) {
            Helper::writeLog('item_lock', $e->getMessage());
        }
    }

    /**
     * 当订单撤回草稿/删除时，需要释放占用库存
     */
    public function cancelBackLog()
    {
        \DB::transaction(function () {
            foreach ($this->items as $item) {
                WarehousesStorageCommoditiesBacklog::cancelByCondition([
                    'commodity_id' => $item->commodity->id,
                    'warehouse_id' => $this->warehouse_id,
                    'source_id' => $this->id,
                ]);
                $item->lock_status = null;
                $item->save();
            }
        });
    }

    /**
     * 当订单删除时，取消对应的机器人拣货作业
     */
    public function cancelRobotOrderJob()
    {
        // 如果订单是 Sorting 状态
        if (self::STATE_SORTING == $this->state) {
            $robotOrderJobs = RobotOrderJob::query()
                ->whereHas('tasks', function (Builder $query) {
                    $query->where([
                        ['orderable_id', $this->id],
                        ['orderable_type', self::class],
                    ]);
                })
                ->whereNotIn('state', [
                    RobotOrderJob::STATE_COMPLETED,
                    RobotOrderJob::STATE_FAILED,
                    RobotOrderJob::STATE_CANCELED,
                ])
                ->orderByDesc('created_at')
                ->get();

            // 如果存在机器人作业
            if ($robotOrderJobs->count() > 0) {
                BatchOutboundOrder::cancelRobotSort($robotOrderJobs);
            }
        }
    }

    /**
     * 当要输出的数据有 meta 字段时
     * ResonseJson 只会输出 meta 的内容
     * 而 订单的 meta 当前只用于保存打水印前的label原始连接，无需展示给用户或者管理员
     * 所以在此重写 toArray方法，将 meta 置为 null，使得能正常输出内容
     */
    public function toArray()
    {
        $this->meta = null;
        return parent::toArray();
    }

    /**
     * 获得不同包材类型的水印
     */
    public function getPackageTypeWatermark()
    {
        if ($this->package_type == static::PACKAGE_TYPE_CUSTOM) {
            return 'PKG';
        }
        if ($this->package_type == static::PACKAGE_TYPE_PLASTIC) {
            return 'PAK';
        }
        if ($this->package_type == static::PACKAGE_TYPE_BUBBLE) {
            return 'PAK-PAD';
        }
        if ($this->package_type == static::PACKAGE_TYPE_BOX) {
            return 'BOX';
        }
        // 下面这个判断是为了兼容历史数据，在is_package = true 但 package_type 未设置的情况下，返回 PKG
        if ($this->is_package) {
            return 'PKG';
        }
        return "";
    }


    /**
     * 标记关联的机器人拣货任务为已完成
     */
    public function markRobotOrderJobTasks()
    {
        $query = RobotOrderJobTask::where('order_completed', false)
                    ->where('orderable_id', $this->id)
                    ->where('orderable_type', self::class);
        if ($query->count() > 0) {
            $query->update(['order_completed' => true]);
        }
    }

    /**
     * 格式化尺寸信息中的图片地址
     * @param mixed $value
     * @return mixed
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function getDimensionInfoAttribute($value)
    {
        $value = \json_decode($value, true);
        if ($value) {
            $value['dimensionImageSrc'] && $value['dimensionImageSrc'] = Helper::ossUrl($value['dimensionImageSrc']);
            $value['parcelImageSrc'] && $value['parcelImageSrc'] = Helper::ossUrl($value['parcelImageSrc']);
            return $value;
        }
    }
}
