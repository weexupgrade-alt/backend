<?php

namespace App;

use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Interfaces\PrintAble;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Models\OrderLogistics;
use App\Observers\UserDisableObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Charge\IChargeable;
use App\Services\ERP\MaBangService;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Lock\SimpleRoughLock;
use App\Services\UserPanel\UserPanelService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Carbon\Carbon;
use DNS1D;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\OutboundOrder
 *
 * @property int $id
 * @property string $orderId
 * @property string|null $shipping_channel_key
 * @property string|null $tracking_no
 * @property string|null $ref_no
 * @property string $package_type
 * @property string $state
 * @property string $type
 * @property string|null $weight
 * @property string|null $remark
 * @property array|null $meta
 * @property int $user_id
 * @property int|null $batch_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $label_fetched
 * @property array|null $label_response
 * @property string|null $actual_weight
 * @property string|null $actual_length
 * @property string|null $actual_width
 * @property string|null $actual_height
 * @property array|null $additional_charges
 * @property string|null $shipping_charge
 * @property string|null $shipping_charge_discount
 * @property string|null $service_charge
 * @property string|null $service_charge_rate
 * @property string|null $fule_charge
 * @property string|null $processing_charge
 * @property string|null $processing_charge_discount
 * @property string|null $packing_charge
 * @property string|null $label_image_url
 * @property array|null $price_table
 * @property string|null $cn22_form_url
 * @property string|null $dhl_packing_id
 * @property string|null $dhl_packing_request_id
 * @property bool|null $dhl_packing_is_closeout
 * @property string|null $shop_name
 * @property string|null $scan_order_at
 * @property string $order_type
 * @property int|null $entry_id
 * @property string|null $sku_info
 * @property string $dimension_unit
 * @property bool $is_package
 * @property int $package_id
 * @property string|null $erp_name
 * @property string|null $erp_order_id
 * @property int $warehouse_id
 * @property string|null $delivery_info
 * @property string|null $delivered_time
 * @property string|null $arrived_shipping_time
 * @property bool $is_imported
 * @property bool $osm_packing_is_closeout
 * @property array|null $charged_meta
 * @property string|null $charged_error
 * @property string|null $charged_failed_at
 * @property array|null $shipping_channel_meta
 * @property string|null $shopify_order_id shopify order id
 * @property string|null $confirm_at
 * @property bool|null $stock_sufficiency true=有货；false=缺货；null=订单处于未确认\已结束\已删除等状态
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $addtion_price_table
 * @property-read mixed $fule_rate
 * @property-read mixed $has_volume_weight
 * @property-read mixed $height
 * @property-read mixed $length
 * @property-read mixed $prices_table
 * @property-read mixed $raw_label_image_url
 * @property-read mixed $show_state
 * @property-read mixed $sort_image_url
 * @property-read mixed $sort_image_urls
 * @property-read mixed $sort_index
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $items
 * @property-read int|null $items_count
 * @property-read \App\UserManagerProfit|null $profit
 * @property-read \App\OrderAddress|null $shipTo
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserStatement[] $userStatements
 * @property-read int|null $user_statements_count
 * @property-read \App\Warehouse|null $warehouse
 * @method static Builder|OutboundOrder adminCanDeleted()
 * @method static \Illuminate\Database\Eloquent\Builder|ShippingOrder byMultiTrackings($trackings)
 * @method static \Illuminate\Database\Eloquent\Builder|ShippingOrder byRefNo($ref_no)
 * @method static \Illuminate\Database\Eloquent\Builder|ShippingOrder byTracking($tracking)
 * @method static Builder|OutboundOrder canDeleted()
 * @method static Builder|OutboundOrder confirmed()
 * @method static Builder|OutboundOrder decideTrashed()
 * @method static Builder|OutboundOrder newModelQuery()
 * @method static Builder|OutboundOrder newQuery()
 * @method static \Illuminate\Database\Query\Builder|OutboundOrder onlyTrashed()
 * @method static Builder|OutboundOrder query()
 * @method static Builder|OutboundOrder whereActualHeight($value)
 * @method static Builder|OutboundOrder whereActualLength($value)
 * @method static Builder|OutboundOrder whereActualWeight($value)
 * @method static Builder|OutboundOrder whereActualWidth($value)
 * @method static Builder|OutboundOrder whereAdditionalCharges($value)
 * @method static Builder|OutboundOrder whereArrivedShippingTime($value)
 * @method static Builder|OutboundOrder whereBatchId($value)
 * @method static Builder|OutboundOrder whereChargedError($value)
 * @method static Builder|OutboundOrder whereChargedFailedAt($value)
 * @method static Builder|OutboundOrder whereChargedMeta($value)
 * @method static Builder|OutboundOrder whereCn22FormUrl($value)
 * @method static Builder|OutboundOrder whereConfirmAt($value)
 * @method static Builder|OutboundOrder whereCreatedAt($value)
 * @method static Builder|OutboundOrder whereDeletedAt($value)
 * @method static Builder|OutboundOrder whereDeliveredTime($value)
 * @method static Builder|OutboundOrder whereDeliveryInfo($value)
 * @method static Builder|OutboundOrder whereDhlPackingId($value)
 * @method static Builder|OutboundOrder whereDhlPackingIsCloseout($value)
 * @method static Builder|OutboundOrder whereDhlPackingRequestId($value)
 * @method static Builder|OutboundOrder whereDimensionUnit($value)
 * @method static Builder|OutboundOrder whereEntryId($value)
 * @method static Builder|OutboundOrder whereErpName($value)
 * @method static Builder|OutboundOrder whereErpOrderId($value)
 * @method static Builder|OutboundOrder whereFuleCharge($value)
 * @method static Builder|OutboundOrder whereId($value)
 * @method static Builder|OutboundOrder whereIsImported($value)
 * @method static Builder|OutboundOrder whereIsPackage($value)
 * @method static Builder|OutboundOrder whereLabelFetched($value)
 * @method static Builder|OutboundOrder whereLabelImageUrl($value)
 * @method static Builder|OutboundOrder whereLabelResponse($value)
 * @method static Builder|OutboundOrder whereMeta($value)
 * @method static Builder|OutboundOrder whereOrderId($value)
 * @method static Builder|OutboundOrder whereOrderType($value)
 * @method static Builder|OutboundOrder whereOsmPackingIsCloseout($value)
 * @method static Builder|OutboundOrder wherePackageId($value)
 * @method static Builder|OutboundOrder wherePackageType($value)
 * @method static Builder|OutboundOrder wherePackingCharge($value)
 * @method static Builder|OutboundOrder wherePriceTable($value)
 * @method static Builder|OutboundOrder whereProcessingCharge($value)
 * @method static Builder|OutboundOrder whereProcessingChargeDiscount($value)
 * @method static Builder|OutboundOrder whereRefNo($value)
 * @method static Builder|OutboundOrder whereRemark($value)
 * @method static Builder|OutboundOrder whereScanOrderAt($value)
 * @method static Builder|OutboundOrder whereServiceCharge($value)
 * @method static Builder|OutboundOrder whereServiceChargeRate($value)
 * @method static Builder|OutboundOrder whereShippingChannelKey($value)
 * @method static Builder|OutboundOrder whereShippingChannelMeta($value)
 * @method static Builder|OutboundOrder whereShippingCharge($value)
 * @method static Builder|OutboundOrder whereShippingChargeDiscount($value)
 * @method static Builder|OutboundOrder whereShopName($value)
 * @method static Builder|OutboundOrder whereShopifyOrderId($value)
 * @method static Builder|OutboundOrder whereSkuInfo($value)
 * @method static Builder|OutboundOrder whereState($value)
 * @method static Builder|OutboundOrder whereStockSufficiency($value)
 * @method static Builder|OutboundOrder whereTrackingNo($value)
 * @method static Builder|OutboundOrder whereType($value)
 * @method static Builder|OutboundOrder whereUpdatedAt($value)
 * @method static Builder|OutboundOrder whereUserId($value)
 * @method static Builder|OutboundOrder whereWarehouseId($value)
 * @method static Builder|OutboundOrder whereWeight($value)
 * @method static \Illuminate\Database\Query\Builder|OutboundOrder withTrashed()
 * @method static \Illuminate\Database\Query\Builder|OutboundOrder withoutTrashed()
 * @mixin \Eloquent
 */
class OutboundOrder extends ShippingOrder implements PrintAble, Auditable, IChargeable
{
    use \Rennokki\QueryCache\Traits\QueryCacheable;
    use HasSnowflakePrimary;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    use \OwenIt\Auditing\Auditable;
    use AssignWarehouse;

    private $chargeManager = null;
    public $chargeOrderType = null;
    public $transferCount = 0;

    const STATE_DRAFT = 'draft';
    const STATE_ACCOUNTING_INVENTORY = 'accounting_inventory';
    const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';
    const STATE_UNCHARGED = 'uncharged';
    const STATE_CHARGING = 'charging';
    const STATE_FINISHED = 'finished';

    const TYPE_DIRECT_ORDER = 'direct_order';
    const TYPE_OUTBOUND_ORDER = 'outbound_order';
    const TYPE_RETURN_ORDER = 'return_order';

    use StateMachine;
    use SoftDeletes;

    protected $with = [
        'items.commodity',
        'shipTo',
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
    ];

    protected $casts = [
        'label_response' => 'json',
        'meta' => 'json',
        'additional_charges' => 'json',
        'price_table' => 'json',
        'charged_meta' => 'json',
        'shipping_channel_meta' => 'json',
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

    protected function confirmToState()
    {
        return static::STATE_ACCOUNTING_INVENTORY;
    }

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT, //草稿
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
                'to' => $this->confirmToState(),
                'before' => function () {
                    $this->beforeConfirm();
                },
                'after' => function () {
                    $this->fireConfirmedEvent();
                    $this->notifyShopify(); //notify shopify
                    $this->performWarehouseHandleItems();
                    $this->translationOrderInfo();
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
                },
            ],
            [
                'name' => 'cancel_confirm',
                'from' => static::STATE_WAITING_FOR_SORT,
                'to' => static::STATE_DRAFT,
                'before' => function () {
                    $this->cancelConfirm();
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
        $this->morphMany(OrderLogistics::class,'order');
    }

    public function shipTo()
    {
        return $this->morphOne(OrderAddress::class, 'orderable');
    }

    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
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
        }else if ($backendTaskMark['action'] === 'delete') {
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
        }else if ($backendTaskMark['action'] === 'confirm') {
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
        $item = $this->items->first();

        return $item->commodity->storageContainerId();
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


    public function fireConfirmedEvent()
    {
        $queue = 'inventory_';
        $i = (int)substr($this->user_id, -1);
        if ($i == 0 || ($i % 2) === 0) {
            $queue .= '2';
        }else {
            $queue .= '1';
        }
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:'.$queue);
        CheckingOrderInventoryJob::dispatch($this->id)
            ->onQueue($queue)
            ->afterCommit();
    }

    //开始分拣
    public function startSort()
    {
        if (true !== $this->isStockSufficiency()) {
            throw new LogicException(__("exceptions.not-enough-inventory-for", ['key' => $this->orderId]));
        }
    }

    public function tryLockStockSufficiency($forceRecount = false)
    {
        //进入等待分拣状态的订单，如果成功锁到库存（确认时当前实际库存-sorting_count>=当前订单需要的库存数）则标记有货，否则标记缺货；
        //如果一个订单包含多个SKU，如SKU1有10个，SKU2有5个；
        //假设SKU1剩余可用库存数为10个，而SKU2剩余可用库存数不足5个，则该订单一个库存都锁不了；
        if (true === $this->stock_sufficiency && !$forceRecount) return false;
        $orderItems = $this->items()->get();
        if (!$orderItems || $orderItems->count() < 1) return false;

        $commodityNeeds = [];
        foreach ($orderItems as $item) {
            if (!isset($commodityNeeds[$item->commodity_id])) {
                $commodityNeeds[$item->commodity_id] = 0;
            }
            $commodityNeeds[$item->commodity_id] += $item->count;
        }
        $canLockSufficiency = true;
        $lockedResult = []; // 如果锁库存成功，则返回所有商品的剩余可用库存
        foreach ($commodityNeeds as $_cId => $_needCount) {
            $commodity = Commodity::withTrashed()->where('id', $_cId)->first();
            $totalCount = $commodity->totalCountByWarehouse($this->warehouse_id);
            $availableCount = $totalCount - $commodity->sortingCountByWarehouse($this->warehouse_id);
            if ($availableCount < $_needCount) {
                $canLockSufficiency = false;
                break;
            }
            $lockedResult[$_cId] = [
                'leftAvailableCount' => $availableCount - $_needCount,
            ];
        }
        \DB::transaction(function () use($orderItems, $canLockSufficiency) {
            if ($canLockSufficiency) {
                foreach ($orderItems as $item) {
                    $item->commodity->addSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                }
                $this->stock_sufficiency = true;
            }else {
                $this->stock_sufficiency = false; //缺货也必须要记录
            }
            $this->save();
        });

        if (true === $this->stock_sufficiency) {
            return $lockedResult;
        }
        return [];
    }

    public function freeStockSufficiency()
    {
        \DB::transaction(function () {
            if (true === $this->stock_sufficiency) {
                $this->items->each(function ($item) {
                    $item->commodity->deduceSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                    BusinessEventsInventory::availableIncreaseEvent($this->user_id, $this->warehouse_id, $item->commodity_id);
                });
            }
            $this->stock_sufficiency = null;
            $this->save();
        });
    }

    /**
     * 订单是否库存充足。
     * @return bool|null
     */
    public function isStockSufficiency(): ?bool
    {
        // ***注意! 当订单处于未确认等情况下，只能返回null，无法返回true or false
        // ***所以，判断是否库存充足，必须用 是否 === bool
        $r = $this->stock_sufficiency;
        if (is_null($r)) return null;
        return $r;
    }

    public function cancelConfirm()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
    }

    //取消分拣
    public function cancelSort()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);

        $this->batch_id = null;
    }

    // 完成分拣
    public function finishSort()
    {
    }

    public function beforeConfirm()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);

        $this->validateOrderItems();
        $this->validateShippingChannel();
        $this->getLabel();

        if ($this->isShippingLabelRequired()) {
            if (!$this->tracking_no || !$this->label_image_url) {
                throw new LogicException('获取Tracking失败..');
            }
        }

        $this->confirm_at = Carbon::now();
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

        if (
            !$shippingChannel->canUseChannel($this->order_type, $this->user_id)
        ) {
            throw new LogicException($this->shipping_channel_key . '渠道不可用 请选择其他渠道');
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

    // 完成扫描
    public function checkFinish()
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
        if (!isset($this->priceTable['sum'])) {
            throw new LogicException('订单无法计算价格');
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
            $url = $this->sortImageUrl() . '?x-oss-process=image' .  $this->labelParams();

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
            $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C39E', 2, 200);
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

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C39E', 2, 200);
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

        $barCodePath = DNS1D::getBarcodePNGPath($this->orderId, 'C39E', 2, 200);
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
        $hasPackage = $this->is_package ? ' PKG' : '';
        $firstLine[] = $warehouseCode . $hasPackage . "\r\n";

        foreach ($this->items as $item) {
            $commodity = $item->commodity;
            if (!$commodity) {
                continue;
            }

            $firstLine[] = "{$commodity->barCode} * {$item->count}  ";
            $secondLine[] = "{$commodity->SKU} * {$item->count}  ";
            $thirdLine[] = "{$commodity->inventoryToDescription($this->warehouse_id)}";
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

                // 新渠道费用更高，补扣
                if ($priceDifference > 0) {
                    $this->user->deduceBalance(
                        $this->warehouse_id,
                        UserPanelService::CHARGE_MODE_MUTI,
                        $this->chargeDetails,
                        $priceDifference,
                        '订单变更渠道',
                        $this->orderId,
                        $this->tracking_no
                    );
                }

                // 新渠道费用更低，返还
                if ($priceDifference < 0) {
                    $this->user->addBalance(
                        -$priceDifference,
                        '订单变更渠道',
                        false,
                        $this->orderId
                    );
                }
            }

            // 除去草稿状态之外的订单 变更时要获取新渠道的Label
            if (!$this->isState(static::STATE_DRAFT)) {
                $this->getLabel();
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
        return (object) $this->fromAddress();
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
        $dhlChannels = array_keys(config('shipping.channel_dhl'));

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
            ->orderBy('id', 'asc')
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
            array_keys(config('shipping.channel_osm')),
            array_keys(config('shipping.channel_exp'))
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

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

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
        });

        self::deleted(function (OutboundOrder $model) {
            $model->requestRefund();
        });

        self::observe(UserDisableObserver::class);
    }
}
