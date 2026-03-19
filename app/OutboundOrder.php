<?php

namespace App;

use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Http\Controllers\Api\Temu\TemuController;
use App\Interfaces\PrintAble;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\LabelChangeLog;
use App\Models\OutboundOrderItemNewBarcode;
use App\Models\OutboundOrderLogistics;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Tiktok\TkOrderOutboundOrderMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Observers\ValidationTrackingObserver;
use App\Services\Business\AsyncTask\ExcelReader\Service\ExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\Charge\IChargeable;
use App\Services\Global\Warehouse\FeatureControlService;
use App\Services\Business\Inventory\Manager\PackingMaterialStockManager;
use App\Services\Global\SnowflakeService;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Internal\Label\LabelService;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\UserPanel\UserPanelService;
use Carbon\Carbon;
use DNS1D;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Mockery\Exception;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * App\OutboundOrder
 *
 * @property int $id
 * @property bool|null $stock_sufficiency
 * @property mixed|null $dhl_packing_is_closeout
 * @property mixed|null $dhl_packing_id
 * @property mixed|null $dhl_packing_request_id
 * @property string $sufficiency
 * @property \App\Warehouse $warehouse
 *
 * @property array|null $state_table
 * @property Collection $items
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\LabelChangeLog[] $labelChangeLogs
 * @protected int $item_count
 * @property string|null $scan_order_at
 * @property int $custom_channel
 * @property array|null $ship_from
 * @property string|null $reference_1
 * @property string|null $reference_2
 * @property string|null $shipping_channel_key
 * @property string|null $warehouse_code
 * @property int|null $third_part_order_id
 * @property bool|null $delivery_expired
 * @package App
 * @property string $orderId
 * @property string|null $tracking_no
 * @property string|null $ref_no
 * @property string|null $package_type
 * @property string $state
 * @property string|null $type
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
 * @property string|float|null $actual_weight
 * @property string|float|null $actual_length
 * @property string|float|null $actual_width
 * @property string|float|null $actual_height
 * @property array|null $additional_charges
 * @property string|null $shipping_charge
 * @property string|null $shipping_charge_discount
 * @property string|null $service_charge
 * @property string|null $service_charge_rate
 * @property string|null $fule_charge
 * @property string|null $processing_charge
 * @property string|null $processing_charge_discount
 * @property string|float|null $packing_charge
 * @property string|null $label_image_url
 * @property string|null $label_md5
 * @property string|null $label_watermark_md5
 * @property string|null $label
 * @property array|null $price_table
 * @property string|null $cn22_form_url
 * @property string|null $shop_name
 * @property string|null $order_type
 * @property int|null $entry_id
 * @property string|null $sku_info
 * @property string $dimension_unit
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
 * @property string|null $async_error
 * @property string|null $charged_failed_at
 * @property array|null $shipping_channel_meta
 * @property string|null $shopify_order_id shopify order id
 * @property string|null $confirm_at
 * @property string $currency 多币种参数
 * @property int $item_count 商品数量
 * @property string|null $sort_area 拣货区域：流通区/rack,密集区/stack,混合/mix
 * @property mixed $dimension_info 尺寸信息
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $pick_failed_at 拣货失败时间
 * @property array|null $addtion_price_table
 * @property int $auto_label
 * @property string|null $bill_third_party_account
 * @property string|null $bill_third_party_postal_code
 * @property bool $is_mws
 * @property string|null $shipment_id
 * @property bool $is_transport
 * @property string|null $last_printed_at 最后一次打印时间
 * @property string|null $sales_name
 * @property string|null $sales_order_id
 * @property string|null $sales_order_meta
 * @property string|null $source 订单来源
 * @property array|null $transport_meta
 * @property string|null $type_backup 旧type备份,以后删除
 * @property bool $is_robot_pickable 是否支持机器人拣货
 * @property string|null $packing_slip_url 箱唛文件
 * @property string|null $packing_list_url 装箱单文件
 * @property string|null $invoice_url 发票文件
 * @property string|null $other_url 其他文件
 * @property string|null $bill_of_landing 提货单
 * @property int|null $sub_box_type 分箱类型
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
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
 * @property-read mixed $total_volume
 * @property-read mixed $width
 * @property-read int|null $has_many_items_count
 * @property-read int|null $items_count
 * @property-read \App\OrderAddress|null $shipTo
 * @property-read \App\OrderAddress|null $shipOrderAddress
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read TemuQueryBatchOrderList|null $temuBatchOrder
 * @property-read TemuQueryCustomerLabelBatchOrderList|null $temuBulkBatchOrder
 * @property-read SfCustomerLabelOrder|null $sfCustomerLabelOrder
 * @property-read SfTransferOrder|null $sfTransferOrder
 * @property-read \App\User|null $user
 * @method static Builder query()
 * @method static Builder outOfStock($isOutOfStock)
 * @method static Builder bySku($sku, $fromDate = null, $endDate = null)
 * @method static Builder contactName($sku, $userId = null)
 * @method static Builder byOrderIdOrTrackingNo($queryMultiOrderId, $userId = null)
 * @method static Builder refNo($queryRefNo, $userId = null)
 * @property string $import_status 订单导入状态 导入状态：importing(导入中)、imported(导入结束)
 * @property string|null $import_start_time 订单导入开始时间
 * @property string|null $import_end_time 订单导入结束时间
 *
 */
class OutboundOrder extends ShippingOrder implements PrintAble, Auditable, IChargeable
{
    protected $table = 'outbound_orders';

    // 导入中 Ids 的 redis KEY
    public const IMPORT_ING_ID_LIST_REDIS_KEY = Helper::REDIS_KEY_PREFIX . "import:outboundIds";

    /**
     * 当前正在执行的后台任务 ID，用于异步任务传递
     * @var int|null
     */
    public static $currentBackendTaskId = null;


    public function getOrderType()
    {
        return OutboundOrder::class;
    }

    protected $dates = [
        'pick_failed_at',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            static::STATE_DRAFT,
            static::STATE_CONFIRMING,
            static::STATE_ACCOUNTING_INVENTORY, //核算库存中
            static::STATE_WAITING_FOR_SORT, //等待分拣
            static::STATE_SORTING, // 分拣中
            static::STATE_SORTED, // 分拣完成
            static::STATE_WAITING_FOR_SUB_BOX,
            static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            static::STATE_WAITING_FOR_PACKING_SLIP,
            static::STATE_WAITING_FOR_TRACKING,
            static::STATE_WAITING_FOR_SHIP,
            static::STATE_WAITING_FOR_MEASUREMENT, // 待几何测量
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED
        ];

        $events = [
            [
                'name' => 'confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CONFIRMING,
            ],
            [
                'name' => 'confirming',
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING],
                'to' => static::STATE_ACCOUNTING_INVENTORY,
                'before' => function () {
                    $this->beforeConfirm();
                },
                'after' => function () {
                    // 结束并发锁
                    $this->deleteBanLock();
                    Cache::lock(LockDefine::invOrderChecking($this->id), 50)->get(function () {
                        \DB::transaction(function () {
                            if ($this->canTransport()) { // 转运订单， 无需核算库存
                                $this->runEvent('waiting_for_packing_slip_confirm');
                            } else {
                                $this->runEvent('accounting_inventory');
                            }
                        });
                    });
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
                    // 批量中转订单，库存锁定后，进入：等待分箱 或者 等待确认分箱 状态
                    if ($this->isSfTransferOrder() || ($this->isTransfer() && $this->noAutoSubBox())) {
                        $this->runEvent('no_sub_box_confirm');
                    } elseif ($this->isTransfer()) {
                        $this->runEvent('waiting_for_sub_box');
                    }
                },
            ],
            [
                'name' => 'cancel_confirm',
                'from' => [static::STATE_CONFIRMING, static::STATE_WAITING_FOR_SORT, static::STATE_ACCOUNTING_INVENTORY],
                'to' => static::STATE_DRAFT,
                'before' => function () {
                    $this->cancelConfirm();
                    $this->cancelBackLog();
                },
                'after' => function () {
                    $this->clearDhlCn22();
                    $this->voidLabel();
                    $this->freeStockSufficiency();
                    $this->deleteBanLock();// 结束并发锁
                    $this->item_count = 0; // 重置商品数量
                    $this->save();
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
                    $this->setPrintedState();
                },
            ],
            [
                // 几何设备扫码出库 扫描完成进入 带测量阶段
                'name' => 'scan_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_WAITING_FOR_MEASUREMENT,
            ],
            [
                //检查完成 进入到未扣费状态
                'name' => 'check_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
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
                'from' => [static::STATE_SORTED,
                    static::STATE_WAITING_FOR_MEASUREMENT,
                    static::STATE_WAITING_FOR_SHIP,
                ],
                'to' => static::STATE_UNCHARGED,
            ],
            [
                'name' => 'deduce_success',
                'from' => [
                    static::STATE_WAITING_FOR_SHIP,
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

                    // 标记关联的混合拣货任务已出库
                    $this->markHybridPickingOrderJobTasks();
                },
            ],
            [
                'name' => 'run_charge',
                'from' => [
                    static::STATE_SORTED,
                    static::STATE_WAITING_FOR_SHIP,
                    static::STATE_UNCHARGED,
                    static::STATE_WAITING_FOR_MEASUREMENT
                ],
                'to' => static::STATE_CHARGING,
                'before' => function () {
                    $lock = Cache::lock($this->orderId . "_charging", 10);
                    if (!$lock->get()) {
                        throw new LogicException(Helper::trans('outbound-order.lock.charging', ['orderId' => $this->orderId]));
                    }
                }
            ],
            [
                'name' => 'revert_charge',
                'from' => [static::STATE_CHARGING, static::STATE_SORTED],
                'to' => static::STATE_UNCHARGED,
            ],
            [  // 等待确认分箱
                'name' => 'waiting_for_sub_box',
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING, static::STATE_ACCOUNTING_INVENTORY, static::STATE_WAITING_FOR_SORT],
                'to' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'before' => function () {
                    $this->subBoxes();
                },
                'after' => function () {
                    $this->checkSubBox();
                }
            ],
            [  // 等待分箱
                'name' => 'no_sub_box_confirm',
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING, static::STATE_ACCOUNTING_INVENTORY, static::STATE_WAITING_FOR_SORT],
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'after' => function () {
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'waiting_for_packing_slip_confirm',
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING, static::STATE_ACCOUNTING_INVENTORY],
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'after' => function () {
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'waiting_for_ship_confirm',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_WAITING_FOR_SHIP,
                'after' => function () {
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'sub_box',
                'from' => static::STATE_WAITING_FOR_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'before' => function () {
                    // 检查订单 item 是否库充足
                    $this->isAllItemsHasBackLog();
                },
                'after' => function () {
                    MessageHelper::createOutboundOrderSubBoxMessage($this->user_id, $this->getOrderId(), $this->warehouse_id);
                }
            ],
            [
                'name' => 'revert_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'after' => function () {
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'confirm_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'before' => function () {
                    // 检查订单 item 是否库充足
                    $this->isAllItemsHasBackLog();
                },
            ],
            [
                'name' => 'confirm_packing_slip',
                'from' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'to' => static::STATE_WAITING_FOR_TRACKING,
                'before' => function () {
                    $this->checkForcePackingSlip();
                    // 自提订单不计算运费
                    if ($this->custom_channel) {
                        return;
                    }
                    $this->calcBaseShippingCharge();
                },
                'after' => function () {
                    $this->autoSetTray();

                    // fedex与ups渠道，自动获取tracking
                    if ($this->autoGetLable()) {
                        $this->runEvent('confirm_tracking');
                    }
                }
            ],
            [
                'name' => 'confirm_tracking',
                'from' => static::STATE_WAITING_FOR_TRACKING,
                'to' => static::STATE_WAITING_FOR_SHIP,
                'after' => function () {
                    $balance = $this->user->getUserForPanelForCurrency($this->currency)['balance'];
                    MessageHelper::createOutboundOrderReadyShippedMessage($this->user_id, $this->getOrderId(), $this->price_table['sum'], $balance, $this->warehouse_id);
                }
            ],
        ];

        $this->createMachine($states, static::STATE_DRAFT, $events);
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->orderId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public static function supportOrderTypes()
    {
        return [
            static::TYPE_OUTBOUND_ORDER,
            static::TYPE_TRANSFER,
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ];
    }


    public const TYPE_SHIPPING_CHANNEL_UPS = 'UPS_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX = 'FedEx_GRD';
    public const TYPE_SHIPPING_CHANNEL_FEDEX_LARGE = 'FedEx_GRD_LARGE';
    public const TYPE_SHIPPING_CHANNEL_TRUCK = 'truck';

    /**
     * 获取订单号前缀， 都将使用 O 开头
     * @return string
     */
    public static function getOrderIdPrefix()
    {
        return 'O';
    }

    /** ------------ 关联数据 -------------- */
    /**
     * 关联到  OrderLogistics ， 暂未使用
     */
    public function logistics()
    {
        $this->morphMany(OutboundOrderLogistics::class, 'order');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function boxes()
    {
        return $this->hasMany(OutboundOrderBox::class, 'order_id')->orderBy('id');
    }

    /**
     * 关联下架方案表
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function backlogs()
    {
        return $this->hasMany(WarehouseStorageCommodityBacklog::class, 'source_id')
            // 所有的状态的下架方案都查询出来，在使用的时候，根据情况来筛选
            ->where('source', WarehouseStorageCommodityBacklog::SOURCE_ORDER);
    }


    /**
     * @return HasOne
     */
    public function packingMaterial()
    {
        return $this->hasOne(PackingMaterial::class, 'id', 'package_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * items
     * @return MorphMany
     */
    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }


    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }


    /**
     * 统计订单下商品数量
     * @return int
     */
    public function getItemCount()
    {
        return $this->items->sum('count');
    }

    /**
     * Temu 小包订单
     */
    public function temuBatchOrder(): HasOne
    {
        return $this->hasOne(TemuQueryBatchOrderList::class, 'outbound_order_id');
    }

    /**
     * Temu 大宗订单
     */
    public function temuBulkBatchOrder(): HasOne
    {
        return $this->hasOne(TemuQueryCustomerLabelBatchOrderList::class, 'bulk_outbound_order_id');
    }

    public function sfCustomerLabelOrder(): HasOne
    {
        return $this->hasOne(SfCustomerLabelOrder::class, 'outbound_order_id');
    }

    public function sfTransferOrder(): HasOne
    {
        return $this->hasOne(SfTransferOrder::class, 'outbound_order_id');
    }

    public function tkOriginalOrder(): belongsToMany
    {
        return $this->belongsToMany(TkOriginalOrder::class, 'tk_order_outbound_order_maps', 'outbound_order_id', 'tk_original_order_id')
            ->using(TkOrderOutboundOrderMap::class)
            ->withTimestamps()
            ->withPivot(TkOrderOutboundOrderMap::$withPivot);
    }

    /**
     * 判断是否是 temu 订单
     */
    public function isTemuOrder(): bool
    {
        if ($this->isSmallOrder()) {
            return $this->temuBatchOrder()->exists();
        }
        return $this->temuBulkBatchOrder()->exists();
    }

    /**
     * 判断是否是 Tiktok 订单
     */
    public function isTiktokOrder(): bool
    {
        return $this->tkOriginalOrder()->exists();
    }

    /**
     * 判断是否是 顺丰订单
     */
    public function isSfOrder(): bool
    {
        return $this->sfCustomerLabelOrder()->exists() || $this->isSfTransferOrder();
    }

    /**
     * @desc 判断是否是顺丰转运类型订单
     * @return bool
     */
    public function isSfTransferOrder(): bool
    {
        return $this->sfTransferOrder()->exists();
    }

    public function getIsSfOrderAttribute()
    {
        return $this->isSfOrder();
    }

    /**
     * 判断是否是 第三方合作平台订单
     */
    public function isPlatformOrder(): bool
    {
        return $this->isTemuOrder() || $this->isTiktokOrder() || $this->isSfOrder();
    }

    public function canDelete()
    {
        return in_array($this->state, static::canDeleteStates())
            && is_null($this->deleted_at);
    }

    public function canAdminDelete()
    {
        return !in_array($this->state, static::adminCanNotDeleteStates());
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
        $actions = ['view'];
        $channel = $this->getShippingChannel(true);
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->deleted_at || $backendTaskMark['action'] === 'delete') {
            return $actions;
        }

        if ($this->canDuplicate() && !$this->isSfOrder()) {
            $actions[] = 'duplicate';
        }

        if (!$this->isSmallOrder()) { // 除了一件代发， 其他订单都可以添加备注
            $actions = array_merge($actions, ['edit-mark']);
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirm') {
                $actions = array_merge($actions, ['confirm']);
                if (!$this->isSfOrder()) {
                    $actions = array_merge($actions, ['edit']);// 顺丰单不允许草稿状态修改
                }
            }
        } elseif ($this->isUserConfirmedState() || in_array($this->state, [static::STATE_SORTED, static::STATE_UNCHARGED])) {
            // 小包订单
            // 去掉渠道显性判断 USPS_FC_PACKAGE 1. 是否可以退回草稿 否
            // 去掉渠道显性判断 USPS_PM 4. 是否可以退回草稿 否
            // 去掉渠道显性判断 USPS_PM_FR_LB 1. 是否可以退回草稿 否
            if ($channel && $channel->canCancelConfirm() && $this->state == static::STATE_WAITING_FOR_SORT && !$this->isPlatformOrder()) {
                $actions[] = 'cancel-confirm';
            } elseif (!$this->isSmallOrder() && $this->state == static::STATE_WAITING_FOR_SORT && !$this->isPlatformOrder()) {
                $actions[] = 'cancel-confirm';
            }
        }

        if ($this->canDelete() && !$this->isPlatformOrder()) {
            $actions[] = 'delete';
        }

        if ($this->isSmallOrder() && $this->isUserDefinedChannelOrder()) {
            $actions[] = 'edit-tracking'; // 补充物流信息
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirming') {
                // 经查：没有 btaskmask confirming 的情况， 观察后可删掉
                Helper::deprecatedLog("OutboundOrder::getUserActions() btaskmask confirming ");
                $actions = array_merge($actions, ['confirm']);
                if (!$this->isSfOrder()) {
                    $actions = array_merge($actions, ['edit']);// 顺丰单不允许草稿状态修改
                }
            }
        }
        if ($this->state == static::STATE_WAITING_FOR_CONFIRM_SUB_BOX) {
            $actions = array_merge($actions, ['show-box', 'confirm-box', 'revert-box']);
        }

        if ($this->state == static::STATE_WAITING_FOR_PACKING_SLIP) {
            $actions[] = 'upload-packing-slip';
        }

        if ($this->canExportSubox()) {
            $actions[] = 'export-box';
        }

        return $actions;
    }

    protected function getAdminActions()
    {
        $actions = ['view'];
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->deleted_at || $backendTaskMark['action'] === 'delete') {
            return $actions;
        }

        if ($this->adminCanDelete()) {
            $actions = array_merge($actions, ['delete']);
        }

        if ($this->isState(static::STATE_WAITING_FOR_SUB_BOX)) {
            $actions[] = 'sub-box';
        }

        if ($this->isState(static::STATE_WAITING_FOR_TRACKING) || $this->isState(static::STATE_WAITING_FOR_SHIP)) {
            $actions[] = 'ship';
        }

        if ($this->isState(static::STATE_UNCHARGED)) {
            $actions[] = 'charging';
        }

        if (!in_array($this->state, [static::STATE_ACCOUNTING_INVENTORY])) {
            if ($this->canEditOrderManually() && $this->isSmallOrder()) {
                if ($this->isUserDefinedChannelOrder()) {
                    $actions[] = 'edit-price';
                }
                $actions[] = 'edit-tracking';
            }
        }

        if (!$this->isSmallOrder() && !in_array($this->state, static::adminCanNotDeleteStates())) {
            $actions[] = 'delete';
        }

        return $actions;
    }

    public function beforeConfirm()
    {
        // 创建确认开始时间热 key 只保留 5 分钟，飞书群确定 202506241800
        // 遵循：业务实体:实体标识:实体属性 这种格式，比如 outbound_order:{id}:confirming
        $key = "outbound_order:{$this->id}:confirm_at";
        Redis::setex($key, 300, now()->toDateTimeString());
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        foreach ($this->items as $item) {
            Commodity::banByTransfer($item->commodity_id, $this->warehouse_id);
        }

        $this->confirm_at = Carbon::now();

        $this->validateOrderItems();
        $this->validateShippingChannel();

        // 一件代发 和 三方直连，需要去拿 label
        if (in_array($this->order_type, [self::TYPE_OUTBOUND_ORDER, self::TYPE_BILL_TO_THIRD])) {
            $this->getLabel('confirm');
        }
        $this->validateLable(); //三方上传订单，验证是否有 label
        if ($this->isSmallOrder() && $this->isShippingLabelRequired()) { // 一件代发的 label 验证
            if (!$this->tracking_no || !$this->label_image_url) {
                throw new LogicException(Helper::trans('outbound-order.validate-shipping-channel.tracking-failed'));
            }
        }
        $this->confirm_at = Carbon::now()->toDateTimeString();
    }

    /**
     * 获取Label
     * @param string $scene
     * @return bool
     */
    public function getLabel($scene = '')
    {
        if ($this->isTransfer()) { //批量中转订单，以 box 为单位来获得label
            $channel = $this->getShippingChannel();
            if (is_null($channel)) {
                throw new LogicException(Helper::trans('outbound-order.shipping.channel-not-found', ['channelKey' => $this->getShippingChannelKey()]));
            }
            foreach ($this->boxes as $boxIndex => $box) {
                $box->getLabel($channel, $boxIndex);
            }
        } else {
            parent::getLabel();

            if (!str_contains($this->label_image_url, 'label-of-pdfs')) {
                // 图片转 pdf
                $this->labelImageToPdfByKafka();
            }
        }
        return true;
    }

    /**
     * 判断当前的 label 是否打过水印
     * @return bool
     */
    public function isWatermarked()
    {
        // 用户自定义渠道，不用打水印直接返回 true, 避免触发打水印操作
        if ($this->isUserDefinedChannelOrder()) {
            return true;
        }

        if (!$this->label_image_url) {
            return false;
        }

        // 如果文件名包含 watermark ， 是打过水印的
        if (str_contains($this->getRawOriginal('label_image_url'), 'watermark')) {
            return true;
        }

        // 走到这里肯定没有 watermark, 那么就看文件名是否包含 orderId，是否 pdf 结尾
        // 如果文件名不包含 orderId, 且 pdf 结尾，说明打过水印
        if (!str_contains($this->getRawOriginal('label_image_url'), $this->orderId) && str_ends_with($this->getRawOriginal('label_image_url'), '.pdf')) {
            return true;
        }

        return false;
    }

    /**
     * @return string|null
     * 获得原始的 label链接 来打水印
     */
    public function getOriginLabelForMark()
    {
        // 如果当前的 label 没有打过水印，那么就用当前的
        // 之所以先这样判断，是因为有时候会存在： meta 中有 origin_label , 但是 label_image_url 是未水印的，例如更换了 label 的情况，
        // 所以需要先判断 label_image_url 是否打过水印，如果没有打过水印，那么就用当前的，并且把当前的保存到 meta
        // 如果打过水印了，那么就看有没有保存 原始的 label, 有的话就用原始的
        if ($this->label_image_url && !$this->isWatermarked()) {
            // 第一次打印，保存 label 原始图片到 meta
            $data = ['origin_label' => $this->attributes['label_image_url']];
            $this->meta = $this->meta ? array_merge($this->meta, $data) : $data;
            $this->save();
            return $this->label_image_url;
        }

        // 走到这里，那就是打过水印的，那么就看有没有保存 原始的 label, 有的话就用原始的
        if ($this->meta && isset($this->meta['origin_label'])) {
            return Helper::ossUrl($this->meta['origin_label']);
        }

        return $this->label_image_url;
    }

    /**
     * Label 图片打水印
     * @return bool
     */
    public function labelImageWatermarkByKafka($scene = '')
    {
        if ($this->isTransfer()) { //防御编程
            Feishu::sendNotifyText("订单{$this->orderId} 尝试打水印，不符合预期", Feishu::LEVEL_WARN);
            return false;
        }

        $originUrl = Helper::ossUrl($this->attributes['label_image_url']);
        if ($originUrl == '') {
            if ($this->isShippingLabelRequired()) {
                // 未发现label
                Helper::WriteLog(
                    'kafka_outbound_label_watermark',
                    "order id : " . $this->getOrderId() . " error  label_image_url is null "
                );
                throw new LogicException(Helper::trans('outbound-order.label.not-found'));
            }
            // 特殊渠道 无需获取label并打水印
            Helper::WriteLog(
                'kafka_outbound_label_watermark',
                " order id : " . $this->getOrderId() . " watermark skiped because label is not required "
            );
            return false;
        }

        $url = $this->getOriginLabelForMark();

        $desc = $this->itemsToDescription();
        $shippingChannel = $this->getShippingChannel();

        if ($this->isThird()) {
            $watermarkParams = [];
        } else {
            $watermarkParams = $shippingChannel->getAttribute('label_watermark_params');
        }

        // 平台自提（上传）
        if (OutboundOrder::TYPE_CUSTOMER_LABEL == $this->order_type) {
            // 构造 label_watermark_md5 信息并保存
            $labelInfo = [
                'tracking_no' => $this->tracking_no,             // 追踪号
                'reference_1' => $this->reference_1,             // 参考号1
                'reference_2' => $this->reference_2,             // 参考号2
                'ref_no'      => $this->ref_no,                  // 只有 temu 创建的时候有值
                'items'       => $this->itemsBarcodeCountDesc(), // 条码1 * 数量&条码2 * 数量 拼接字符串
            ];
        } else {
            // 其他订单
            // 构造 label_watermark_md5 信息并保存
            $labelInfo = $this->getLabelInfoForMd5();
        }

        // 追加水印参数
        // 过滤掉换行符号
        $labelInfo['watermarkDesc'] = str_replace("\r\n", "", $desc);
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'watermark', $this->orderId);
        $this->label_watermark_md5 = $labelMd5Suffix;
        $this->save();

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
        $message['labelMd5Suffix'] = $this->label_watermark_md5;
        $message['sort_area'] = $this->sort_area;
        // 如果是在后台任务中执行，将任务ID传递给Kafka消息，用于异步失败处理
        if (self::$currentBackendTaskId) {
            $message['backendTaskId'] = self::$currentBackendTaskId;
        }

        $desc = str_replace("\r\n", "\n", $desc);
        $pos = $watermarkParams['g'] ?? 'sw';
        $message['watermark'] = [
            'type' => 'text',
            'text' => $desc,
            'x' => (int)($watermarkParams['x'] ?? 0),
            'y' => (int)($watermarkParams['y'] ?? 0),
            'pos' => $this->isThird() ? ['ne', 'sw'] : [$pos],
            "size" => $this->isThird() ? 6 : 8,
            "color" => "black",
            "lineHeight" => $this->isThird() ? 6 : 8,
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

        $rawUrl = $this->getRawOriginal('label_image_url');
        $url = Helper::ossUrl($rawUrl);

        if ($url == null) {
            Helper::WriteLog(
                'kafka_outbound_label_to_pdf',
                "skiped OrderId : " . $this->getOrderId() . " sort_image_url is null "
            );
            return false;
        }

        // 转换前增加裁剪参数 https://cdn-assets.iannil.net/label-of-images/2023/11/label-image-of-1071-R825282311060017?x-oss-process=image/rotate,90/resize,w_1200,limit_0/crop,w_1200,h_1800
        $url .= '?' . $this->labelCropParams();

        $taskHash = hash('sha256', 'outboundorder_label' . $url);

        //生产消息提交给Kafka
        $message = array();
        $message['taskHash'] = $taskHash;
        $message['taskType'] = 'OutboundOrderLabelImageToPdf';
        $message['apiType'] = 'image-convert';
        $message['ids'] = $this->id;
        $message['fileUrls'] = [$url];
        $message['labelMd5Suffix'] = $this->label_md5;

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
            throw new LogicException(Helper::trans('outbound-order.validate-order-items.duplicate-items'));
        }

        $exists = collect($commodityIds)->every(function ($value, $key) {
            return Commodity::find($value);
        });
        if (!$exists) {
            throw new LogicException(Helper::trans('outbound-order.validate-order-items.unknown-items'));
        }
    }

    /**
     * 订单扫描出库的时候，校验订单的商品是否正确
     * @param $scanOrderItemParams
     * @return void
     * @throws LogicException
     */
    public function validateScanOrderItems($scanOrderItemParams = null): void
    {
        try {
            if (empty($scanOrderItemParams)) {
                throw new LogicException(Helper::trans('outbound.validate.no-scan-items'));
            }
            // 这里要看下进来的产品barcode 有没有两个相同的
            $barcodes = collect($scanOrderItemParams)->duplicates('barcode')->isNotEmpty();
            if ($barcodes) {
                // 扫描的时候，存在多个 barcode 的情况， 推送飞书，后续详细检查
                Feishu::sendNotifyText(
                    "🚨 订单 {$this->orderId} 扫描的时候，存在多个 barcode 的情况，🔎 数据构成：" .
                    PHP_EOL .
                    json_encode($scanOrderItemParams, JSON_PRETTY_PRINT),
                    Feishu::LEVEL_WARN
                );
                // 正常给通过， 不影响正常出库
                return;
            }
            // 全部查出来，避免每次都查询数据库
            $orderItems = $this->items;
            $commoditys = Commodity::query()
                ->whereIn('barCode', collect($scanOrderItemParams)->pluck('barcode')->unique()->toArray())
                ->get()
                ->keyBy('barCode');

            // 检查扫描的产品信息和订单内的产品信息是否匹配
            foreach ($scanOrderItemParams as $scanItem) {
                $barCode = $scanItem['barcode'] ?? null;
                $count = $scanItem['count'] ?? null;
                throw_if(
                    !$barCode || !$count,
                    LogicException::class,
                    Helper::trans("outbound-order.scan-order-items.incomplete-info")
                );
                throw_if(
                    empty($commoditys[$barCode]),
                    LogicException::class,
                    Helper::trans("outbound-order.scan-order-items.commodity-not-exists", ['barCode' => $barCode])
                );
                throw_if(
                    $orderItems->where('commodity_id', $commoditys[$barCode]->id)->where('count', $count)->isEmpty(),
                    LogicException::class,
                    Helper::trans("outbound-order.scan-order-items.commodity-not-match", ['barCode' => $barCode])
                );
            }
        } catch (LogicException $e) {
            // 暂时先都给过，出问题，推飞书，再检查是否需要修改校验逻辑
            Feishu::sendNotifyText(
                "🚨 订单 {$this->orderId} 扫描的时候，存在问题，🔎 错误信息：{$e->getMessage()}",
                Feishu::LEVEL_WARN
            );
            // 单元测试环境下，抛出异常，方便测试
            if (App::environment('testing')) {
                throw $e;
            }
            return;
        }
    }

    public function validateShippingChannel($throw = true, $scanParams = null)
    {
        if (!$this->isSmallOrder()) {
            return true;
        }

        // 以下为一件代发的逻辑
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

        if (empty($this->shipping_channel_key)) {
            throw new LogicException(Helper::trans('exceptions.shipping-channel-required'));
        }


        $isGetMaxInWeight = false;
        if ((!$scanParams || !$scanParams['weight']) && $this->package_type && !$this->actual_weight) {
            $warehouse = Warehouse::find($this->warehouse_id);
            $weight = ShippingOrder::itemsSumWeightWithPackage($this->items, $this->package_type, $warehouse);
            $isGetMaxInWeight = true;
        }

        $shippingChannel = $this->getShippingChannel();

        if ($shippingChannel->getAttribute('disabled') == 'true') {
            throw new LogicException(Helper::trans('outbound-order.channel.disabled', ['channelKey' => $this->shipping_channel_key]));
        }

        // 命中不发货地区邮编
        if ($shippingChannel->isBlockArea($this->getCustomPostalCode())) {
            throw new LogicException(Helper::trans('outbound-order.shipping.postal-code-not-supported', ['postalCode' => $this->getCustomPostalCode()]));
        }

        //体积重和产品重取最大重
        //没有传入$scanParams或 $scanParams['weight'] 等于没有传入重量时都去获取最大重
        if ($isGetMaxInWeight || (!$scanParams || !$scanParams['weight'])) {
            $weight = $shippingChannel->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);
        }

        Helper::WriteLog('zipto_charging', '[' . $this->id . '] ' . json_encode([$this->state, $this->orderId, "ItemsCount: {$this->items->count()}", $this->shipping_channel_key, $weight, $length, $width, $height]));
        $errors = $shippingChannel->available($weight, $length, $width, $height);
        Helper::WriteLog('zipto_charging', '[' . $this->id . '] ' . json_encode([$this->state, $this->orderId, $errors]));

        if ($throw && count($errors) > 0) {
            throw new LogicException(Helper::trans('exceptions.shipping-channel-errors', ['shipping-channel-errors' => $this->shippingChannelErrorsToString($errors)]));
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
        if ($this->order_type == OutboundOrder::TYPE_TRANSFER) {
            // 批量中转的订单撤回到 等待发货
            $this->state = OutboundOrder::STATE_WAITING_FOR_SHIP;
        }
        // 扫描时间改为 null
        $this->scan_order_at = null;
        // 清空扫描时填写的实重实长实宽实高
        $this->actual_weight = null;
        $this->actual_length = null;
        $this->actual_width = null;
        $this->actual_height = null;
        $this->save();
    }


    // IChargeable implements
    public function runCharge()
    {
        Helper::WriteLog('charging_queue', '[runCharge] OrderId: ' . $this->orderId);

        \DB::transaction(function () {
            $this->refresh(); // 获得最新状态

            if ($this->state == static::STATE_FINISHED) {
                throw new LogicException(Helper::trans("outbound-order.charge.duplicate"));
            }

            if (!$this->canRunEvent('deduce_success')) {
                throw new LogicException(Helper::trans('outbound-order.charge.invalid-status'));
            }

            // 保存计费价目明细、保存PriceTable、减库存、减包材库存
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

            if ($this->isTransfer()) {
                MessageHelper::createOutboundOrderShippedMessage($this->user_id, $this->getOrderId(), $this->warehouse_id);
            }
        });
    }

    //扣减库存
    public function deduceInventory()
    {

        $this->items->each(function ($item) {
            $manager = $item->getInventoryManager(InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER);
            $manager->setExternalData(['warehouse_id' => $this->warehouse_id]);
            $manager->setMeta($this->orderId);
            $manager->doInventory();
        });

        $this->stock_sufficiency = null;
        $this->save();
        // 扣减包材库存
        $this->deducePackingMaterialStock();
    }

    /**
     * 扣包材库存
     * - 2种扣包材库存的方式，
     * - 1. 一件代发/三方面单 根据当前使用的包材 扣减
     * - 2. 批量中转单 根据本次出库订单的箱子使用的包材，每个箱子扣减对应仓库的包材库存
     * - packing_material_id 为 0 或 null 的箱子跳过
     */
    public function deducePackingMaterialStock()
    {
        $manager = app(PackingMaterialStockManager::class);
        // 如果是一件代发/三方面单
        if ($this->isTransfer()) {
            $boxes = $this->boxes;
            if ($boxes->isNotEmpty()) {
                $useMap = [];
                foreach ($boxes as $box) {
                    $pmId = intval($box->packing_material_id);
                    if ($pmId > 0) {
                        $useMap[$pmId] = ($useMap[$pmId] ?? 0) + 1;
                    }
                }
                if (!empty($useMap)) {
                    foreach ($useMap as $packingMaterialId => $quantity) {
                        /** @var PackingMaterialStockManager $manager */
                        $manager->decrease($packingMaterialId, $this->warehouse_id, $quantity);
                    }
                }
            }
        } else {
            // 获取这个订单的包材 id
            $packingMaterialId = $this->package_id ?? 0;
            if ($packingMaterialId > 0) {
                /** @var PackingMaterialStockManager $manager */
                $manager->decrease($packingMaterialId, $this->warehouse_id, 1);
            }
        }
    }

    public function chargeItems()
    {
        if ($this->isTransfer()) { // 之所以先判断 transfer，是因为 transfer + pac_ss 也需要保存费用 #4209
            return $this->getChargeManager()->chargeItemsSelected();
        }

        // 去掉渠道显性判断 PAC_SS 1. 费用项目是否为空
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->getShippingChannel();

        if ($shippingChannel && $shippingChannel->isChargeEmpty($this)) { /** @phpstan-ignore-line */
            return [];
        }
        return $this->getChargeManager()->chargeItemsSelected();
    }

    public function supportOrderType($orderType)
    {
        return in_array($orderType, [
            static::TYPE_OUTBOUND_ORDER,
            static::TYPE_RETURN_ORDER,
            static::TYPE_TRANSFER,
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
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
                throw new LogicException(Helper::trans('outbound-order.charge.unsupported-type'));
            }

            $this->chargeManager = $this->chargeItemsMap()[$orderType];
        }

        return $this->chargeManager;
    }

    //重新称重：https://github.com/zipto/backend-app/issues/3193
    public function calCommodityWeight()
    {
        //判断订单是否是单一SKU
        $items = $this->items;
        if (count($items) != 1) {
            return;
        }
        $orderItem = $items->first();

        // 确保有实重才更新
        $actualWeight = $this->actual_weight;
        if (!$actualWeight || $actualWeight <= 0) {
            return;
        }

        // 减去包材重量
        if ($this->package_id) {
            $material = PackingMaterial::find($this->package_id);
            if ($material) {
                $actualWeight -= $material->weight;
            }
        }

        $commodity = $orderItem->commodity;

        $totalCommodityWeight = $commodity->weight * $orderItem->count;
        if (abs($actualWeight - $totalCommodityWeight) / $totalCommodityWeight > 0.3) { // 更新重量只能浮动在 30% 以内
            return;
        }

        // 计算单个商品的重量， 保留两位小数
        $weight = round($actualWeight / $orderItem->count, 2);

        if ($weight > $commodity->weight) { //更新重量
            Helper::writeLog('outbound-calc-commodity-weight', "订单号：{$this->orderId}，商品ID：{$commodity->barCode}，数量：{$orderItem->count} 包材: {$this->package_id} 原重量：{$commodity->weight}，更新为重量：{$weight}");
            $commodity->weight = $weight;
            $commodity->save();
        }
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
        if (!$this->isSmallOrder()) {
            return;
        }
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

    /**
     * 结束并发锁
     */
    public function deleteBanLock(): void
    {
        $typeLock = SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $this->orderId;
        SimpleRoughLock::delete($typeLock);
    }

    public function getLabelImageUrlAttribute()
    {
        if (isset($this->attributes['label_image_url']) && $this->attributes['label_image_url']) {
            if (str_contains($this->attributes['label_image_url'], 'images-to-pdf')) {
                return $this->attributes['label_image_url'];
            }
        }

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

        return $imageUrl;
    }

    public function getCn22FormUrlAttribute()
    {
        if (isset($this->attributes['cn22_form_url'])) {
            return Helper::ossUrl($this->attributes['cn22_form_url']);
        }
        return null;
    }

    /**
     * @desc 保存 CN22FormUrl 转换为oss相对路径
     * @param $value
     * @return void
     */
    public function setCn22FormUrlAttribute($value): void
    {
        $this->attributes['cn22_form_url'] = Helper::ossPath($value);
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

    /**
     * label 修改记录
     * @return MorphMany
     */
    public function labelChangeLogs()
    {
        return $this->morphMany(LabelChangeLog::class, 'orderable');
    }

    /**
     * @deprecated
     */
    public function addBarCodeToImage($imageUrl)
    {
        Helper::deprecatedLog("addBarCodeToImage");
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
            Log::info($this->id . ' -> ' . $e->getMessage());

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
     * @param string $itemTarget
     * @return string
     */
    public function itemsToDescription($itemTarget = '')
    {
        $firstLine = [];
        $secondLine = [];
        $thirdLine = [];

        $warehouse = Warehouse::find($this->warehouse_id);
        $warehouseCode = $warehouse ? $warehouse->state : 'IL';
        $hasPackage = $this->package_type ? ' ' . $this->getPackageTypeWatermark() : '';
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
     * 获取订单商品条码和数量描述
     * @return string
     */
    public function itemsBarcodeCountDesc()
    {
        $itemsArray = [];
        /** @var OrderItem $item */
        foreach ($this->items as $item) {
            $commodity = $item->commodity;
            if (!$commodity) { /** @phpstan-ignore-line */
                continue;
            }
            $itemsArray[] = "{$commodity->barCode} * {$item->count}";
        }
        $itemsString = implode('&', $itemsArray);
        return $itemsString;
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
                throw new LogicException(Helper::trans('outbound-order.shipping-channel.same-as-old'));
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
                    throw new LogicException(Helper::trans('exceptions.invalid-shipping-price', ['price' => $newPrice['error']]));
                }

                $this->savePriceTable();
                // TODO 这种费用调整不太好改 待优化
                $this->getChargeManager()->syncChargeDetails();

                $priceDifference = $newPrice['sum'] - $beforePrice['sum'];

                $warehouse = Warehouse::query()->findOrFail($this->warehouse_id);
                // 新渠道费用更高，补扣
                if ($priceDifference > 0) {
                    // @codingStandardsIgnoreStart
                    $this->user->deduceBalance(
                        $this->warehouse_id,
                        UserPanelService::CHARGE_MODE_MUTI,
                        $this->chargeDetails,
                        $priceDifference,
                        // @codingStandardsIgnoreLine
                        '订单变更渠道',
                        $warehouse->currency,
                        $this->orderId,
                        $this->tracking_no
                    );
                    // @codingStandardsIgnoreEnd
                }

                // 新渠道费用更低，返还
                if ($priceDifference < 0) {
                    // @codingStandardsIgnoreStart
                    $this->user->addBalance(
                        -$priceDifference,
                        // @codingStandardsIgnoreLine
                        '订单变更渠道',
                        $warehouse->currency,
                        false,
                        $this->orderId
                    );
                    // @codingStandardsIgnoreEnd
                }
            }


            $this->save();
        });
    }

    public function getWeightAttribute()
    {
        // 如果扫描时，有提交实重， 那么很显然就是实重
        if ($this->actual_weight) {
            return $this->actual_weight;
        }

        // 否则：应该是， 产品累加重量 + 包材重量
        $weight = $this->itemsWeight();
        if ($this->package_id) {
            $material = PackingMaterial::find($this->package_id);
            if ($material) {
                $weight += $material->weight;
            }
        }

        return $weight;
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

        if (!$this->getShippingChannel()) {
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

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function shipOrderAddress()
    {
        return $this->hasOne(OrderAddress::class, 'orderable_id', 'id');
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
        return '';
    }

    /**
     * @desc 获取需要申请 manifests 的订单
     * @param int $warehouseId
     *
     * @return array
     */
    public static function getDHLOrdersWithoutManifests(int $warehouseId): array
    {
        $shippingList = ShippingChannel::all();
        $dhlChannels = $shippingList->filter(function ($item) {
            $in = ['us_dhl'];
            return in_array(strtolower($item->class), $in);
        })->pluck('key')->toArray();
        $orders = OutboundOrder::with('shipTo', 'shipOrderAddress')
            ->whereNotNull('tracking_no')
            ->whereNotNull('dhl_packing_id')
            ->where('is_imported', false)
            ->where('warehouse_id', $warehouseId)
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

    /**
     * @return $this
     * @throws LogicException
     */
    public function appendShowAttribute()
    {
        $this->isUserDefinedChannelOrder = $this->isUserDefinedChannelOrder();
        $this->trackUrl = $this->getTrackUrl();
        $this->shipping_channel_detail = $this->getShippingChannel();
        $this->label = null;
        if ($this->label_image_url) {
            $this->label = $this->getLabelImageUrlAttribute();
            if (!str_contains($this->label_image_url, 'label-of-pdfs')) {
                $this->label_image_url = route('images-to-pdf', ['image-urls' => [$this->label_image_url]]);
                $this->label = $this->label_image_url;
            }
        }
        foreach ($this->items as &$item) {
            $item->commodity->totalCountByWarehouse = $item->commodity->totalCountByWarehouse($this->warehouse_id);
            $item->otherSortingCount = $item->otherSortingCount();
        }
        unset($item);
        return $this;
    }


    /**
     * 用于获得分拣时 sku 的库存信息：
     * @param  $commodityWarehouses  CommodityWarehouse 以 warehouse_id-commodity_id 组装集合
     * @param  $haveTransferStatus  bool 是否包含 transfer_status (默认为 true)
     */
    public function getSortDetail($commodityWarehouses = [], $haveTransferStatus = true)
    {
        $skuStatus = []; //sku 的库存状态统计
        $this->items = $this->items->map(function ($item) use (&$skuStatus, $commodityWarehouses, $haveTransferStatus) {
            $commodityWarehouse = $commodityWarehouses[$this->warehouse_id . '-' . $item->commodity_id] ?? null;
            $item['area'] = $commodityWarehouse ? $commodityWarehouse->storage_area : $item->commodity->getOutboundArea($this->warehouse_id);
            if ($this->stock_sufficiency === false) {
                // 计算一下，如果 sorting_count + 当前需要数量 > 库存数量，那么就是缺货； 不然就显示为有货;
                // https://github.com/zipto/backend-app/issues/2426#issuecomment-2025239131
                $totalCount = $commodityWarehouse ? $commodityWarehouse->total_mounted_count : $item->commodity->totalCountByWarehouse($this->warehouse_id);
                $sortingCount = $commodityWarehouse ? $commodityWarehouse->sorting_count : $item->commodity->sortingCountByWarehouse($this->warehouse_id);
                $item['status'] = $totalCount < $sortingCount + $item->count ? OrderItem::SKU_INSUFFINCIENCY : OrderItem::SKU_SUFFINCIENCY;
            } else {
                $item['status'] = $item['lock_status'] ? $item['lock_status'] : OrderItem::SKU_INSUFFINCIENCY;
            }
            $skuStatus[$item['status']] = $item['status'];
            if ($haveTransferStatus) {
                $transferTask = WarehouseStorageTask::where([
                    'source_id' => $this->id,
                    'commodity_id' => $item->commodity->id,
                ])->latest()->first();
                $item['transfer_status'] = $transferTask && $transferTask->count > 0 ? $transferTask->status : null;
            }
            return $item;
        });

        if ($this->stock_sufficiency === false) {
            // 如果订单本身为缺货，则不用考虑具体sku，直接为缺货
            $this->sufficiency = OrderItem::SKU_INSUFFINCIENCY;
        } elseif (isset($skuStatus[OrderItem::SKU_CONTAINER_INSUFFINCIENCY])) {
            // 如果有 sku 储位容量不足，则订单状态置为储位容量不足
            $this->sufficiency = OrderItem::SKU_CONTAINER_INSUFFINCIENCY;
        } elseif (isset($skuStatus[OrderItem::SKU_INSUFFINCIENCY])) {
            $this->sufficiency = OrderItem::SKU_INSUFFINCIENCY;
        } else {
            $this->sufficiency = OrderItem::SKU_SUFFINCIENCY;
        }
    }

    public static function calcRef2($userId, $type)
    {
        $today = date('Ymd');
        $namespace = 'bulk_delivery_ref2' . $userId . $today . $type;
        $id = Incrementer::nextVal($namespace);
        $typeUpper = strtoupper($type);
        return "{$today}_{$userId}_{$typeUpper}_{$id}";
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());

        // 注册观察者，监听 creating事件，进行tracking_no的参数验证
        self::observe(ValidationTrackingObserver::class);

        self::creating(function (OutboundOrder $model) {
            // 不能创建 vc 订单
            if ($model->order_type == OutboundOrder::TYPE_VC) {
                throw new LogicException(Helper::trans('outbound-order.vc.unsupported-type'));
            }

            if ($model->erp_name) {
                $order = OutboundOrder::where('erp_name', $model->erp_name)
                    ->where('erp_order_id', $model->erp_order_id)
                    ->where('user_id', $model->user_id)
                    ->first();
                if ($order) {
                    throw new LogicException(Helper::trans('outbound-order.erp.duplicate-order', ['erpName' => $model->erp_name, 'erpOrderId' => $model->erp_order_id, 'ziptoOrderId' => $order->orderId]));
                }
            }

            // 大宗订单 需要填充 reference_2
            if (!$model->isSmallOrder() && !$model->reference_2) {
                $model->reference_2 = self::calcRef2(
                    $model->user_id,
                    $model->order_type
                );
            }
            $model->holdEntryBox(true);

            // 检查仓库是否支持创建该类型的出库单
            FeatureControlService::checkWarehouseFeature($model->warehouse_id, FeatureControlService::FEATURE_OUTBOUND_CREATE, $model->order_type);
            if ($model->shipping_channel_key) {
                // 检查渠道是否支持创建出库单
                FeatureControlService::checkChannelFeature($model->shipping_channel_key, FeatureControlService::FEATURE_OUTBOUND_CREATE, $model->warehouse_id, $model->order_type);
            }
        });

        self::updating(
            function ($model) {
                /** @var OutboundOrder $model */
                // erp_order_id 去重 ， 注意：已软删除订单不参与 ERP 单号去重
                if ($model->erp_name && !$model->trashed()) {
                    $order = OutboundOrder::where('erp_name', $model->erp_name)
                        ->where('id', '!=', $model->id)
                        ->where('user_id', $model->user_id)
                        ->where('erp_order_id', $model->erp_order_id)->first();
                    if ($order) {
                        throw new LogicException(Helper::trans('outbound-order.erp.duplicate-order', ['erpName' => $model->erp_name, 'erpOrderId' => $model->erp_order_id, 'ziptoOrderId' => $order->orderId]));
                    }
                }
                $model->holdEntryBox(true);

                // 如果出库单修改涉及到渠道 或者 是 仓库 则需要重新检查一下是否支持
                if ($model->isDirty('shipping_channel_key') || $model->isDirty('warehouse_id')) {
                    // 检查仓库是否支持创建该类型的出库单
                    FeatureControlService::checkWarehouseFeature($model->warehouse_id, FeatureControlService::FEATURE_OUTBOUND_CREATE, $model->order_type);
                    if ($model->shipping_channel_key) {
                        // 检查渠道是否支持创建出库单
                        FeatureControlService::checkChannelFeature($model->shipping_channel_key, FeatureControlService::FEATURE_OUTBOUND_CREATE, $model->warehouse_id, $model->order_type);
                    }
                }

                // 更新 label_image_url 时，进行 label 一致性检查
                // label_image_url 有值，label_md5 有值或者 label_watermark_md5 有值，label_image_url 有变动
                if ($model->isDirty('label_image_url') && ($model->label_md5 || $model->label_watermark_md5) && $model->label_image_url) {
                    $model->validateLabelConsistency($model->label_image_url);
                }
            }
        );

        self::deleting(function (OutboundOrder $model) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);

            // 如果这里拿不到锁，说明正在操作库存，此时不能删除
            $lock = Cache::lock($model->getDeleteLock(), 20);
            if (!$lock->get()) {
                throw new LogicException(Helper::trans('outbound-order.deleting.locked-inventory'));
            }

            // 作废订单 释放占用数量
            $model->freeStockSufficiency();
            $model->cancelBackLog();

            // 取消对应的机器人拣货作业
            $model->cancelRobotOrderJob();

            // 取消对应的混合拣货作业
            $model->cancelHybridPickingOrderJob();
        });

        self::saving(function (OutboundOrder $model) {
            // Note: 暂时不知道什么原因，更新时会尝试写入这两个不存在的字段，这里删掉
            unset($model['backendTaskMark']);
            unset($model['backendTaskMarkLoaded']);
        });

        self::deleted(function (OutboundOrder $model) {
            $model->requestRefund();
            $model->releaseEntryBox();
        });

        self::created(
            function ($model) {
                $model->holdEntryBox();
            }
        );

        self::updated(
            function ($model) {
                $model->holdEntryBox();
            }
        );

        self::observe(UserDisableObserver::class);
    }

    /**
     * 检查订单是否可以机器人拣货
     * @return bool
     */
    public function checkRobotPickable()
    {
        // 只有 IL1 仓库支持机器人拣货
        if ($this->warehouse_id != 1) {
            return false;
        }

        try {
            foreach ($this->items as $item) {
                // 统计发货区域
                $storageArea = Commodity::getOutboundAreaStatic($item->commodity_id, $this->warehouse->id);
                RobotOrderJob::checkStorageAvailable($this, $item->commodity_id, $storageArea);
            }
            $this->is_robot_pickable = true;
            $this->save();
        } catch (LogicException $e) {
            // 无法使用机器人拣货
            Helper::writeLog('outbound-orders-check-robot-pickable', $this->orderId . "\n" . $e->getMessage());
        }

        return $this->is_robot_pickable;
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
                    ]);
                })
                ->whereNotIn('state', [
                    RobotOrderJob::STATE_SORTED,
                    RobotOrderJob::STATE_SCANNED,
                    RobotOrderJob::STATE_OUTBOUND,
                    RobotOrderJob::STATE_COMPLETED,
                    RobotOrderJob::STATE_FAILED,
                    RobotOrderJob::STATE_CANCELED,
                ])
                ->orderByDesc('created_at')
                ->get();

            // 如果存在机器人作业
            if ($robotOrderJobs->count() > 0) {
                OutboundOrderPickingBatch::cancelRobotSort($robotOrderJobs);
            }
        }
    }

    /**
     * 当订单删除时，取消对应的混合拣货作业
     */
    public function cancelHybridPickingOrderJob()
    {
        // 如果订单是 Sorting 状态
        if (self::STATE_SORTING == $this->state) {
            $hybridPickingOrderJobs = HybridPickingOrderJob::query()
                ->whereHas('tasks', function (Builder $query) {
                    $query->where([
                        ['orderable_id', $this->id],
                    ]);
                })
                ->whereNotIn('state', [
                    HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
                    HybridPickingOrderJob::STATE_SCANNED,
                    HybridPickingOrderJob::STATE_OUTBOUND,
                    HybridPickingOrderJob::STATE_COMPLETED,
                    HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL,
                    HybridPickingOrderJob::STATE_CANCELED,
                ])
                ->orderByDesc('created_at')
                ->get();

            // 如果存在机器人作业
            if ($hybridPickingOrderJobs->count() > 0) {
                OutboundOrderPickingBatch::cancelHybridPicking($hybridPickingOrderJobs);
            }
        }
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
        return "";
    }


    /**
     * 标记关联的机器人拣货任务为已完成
     */
    public function markRobotOrderJobTasks()
    {
        RobotOrderJobTask::orderComplete($this->id);
    }

    /**
     * 标记关联的混合拣货任务为已完成
     */
    public function markHybridPickingOrderJobTasks()
    {
        HybridPickingOrderJobTask::orderComplete($this->id);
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

    public function trackings($insertBr = false, $brCount = 2)
    {
        if ($this->isNotTransfer()) { // 非批量中转的订单，直接返回订单的tracking_no 即可
            return $this->tracking_no;
        }

        $boxes = $this->boxes;
        $s = [];
        foreach ($boxes as $key => $box) {
            $tracking = $box->tracking_no;
            $s = Helper::appendStr($s, $key, $tracking, $insertBr, $brCount);
        }
        return implode('', $s);
    }

    /**
     * 从缓存中生成SKU的组合。（因为暂不排除SKU被改的可能，这里没做到极致的缓存，后面有需要再做。）
     *
     * @param bool $insertBr
     * @param int $brCount
     */
    public function getCachedSkus($insertBr = false, $brCount = 2)
    {
        $items = $this->items;
        $ret = [];
        for ($i = 0; $i < count($items); $i++) {
            $bulk = $items[$i]->commodity;
            $sku = $bulk ? $bulk->SKU : "";
            $ret = Helper::appendStr($ret, $i, $sku, $insertBr, $brCount);
        }
        return implode('', $ret);
    }

    public function chargeItemsMap()
    {
        return [
            static::TYPE_OUTBOUND_ORDER => new Services\Business\Charge\Manager\OutboundOrderManager($this),
            static::TYPE_RETURN_ORDER => new Services\Business\Charge\Manager\ReturnOrderClaimManager($this),
            static::TYPE_TRANSFER => new Services\Business\Charge\Manager\TransferManager($this),
            static::TYPE_CUSTOMER_LABEL => new Services\Business\Charge\Manager\CustomerLabelManager($this),
            static::TYPE_BILL_TO_THIRD => new Services\Business\Charge\Manager\BillToThirdManager($this),
        ];
    }

    // 大宗换标费折扣
    public function getChangeBarcodeChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_CHANGE_BARCODE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }


    public function canTransport()
    {
        return $this->is_transport;
    }

    // 大宗包材费折扣
    public function getPackageChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }


    // 大宗运费折扣
    public function getShippingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $this->getShippingChannelKey()
        );
    }

    // 大宗处理费折扣
    public function getProcessingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }


    // 大宗自提费折扣
    public function getPickupSelfChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::getDiscountTypeMap($this),
            UserPanelService::NAME_PICKUP_SELF,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function getShippingChannelKey()
    {
        return $this->shipping_channel_key;
    }


    public function countItems()
    {
        $count = 0;
        $items = $this->items;
        foreach ($items as $item) {
            $count = $count + $item->count;
        }
        return $count;
    }

    // 判断是否需要自动分箱 （总数量/总sku数<3 不需要分箱）
    public function noAutoSubBox()
    {
        $skus = explode(";", $this->skus());
        $itemsTotal = $this->countItems();

        return round($itemsTotal / count($skus), 1) < 3;
    }

    public function releaseEntryBox()
    {
        $boxes = InboundOrderBox::where('order_id', $this->id)->get();
        foreach ($boxes as $box) {
            $box->holdOrder(null);
        }
    }

    public function holdEntryBox($dryHold = false)
    {
        $boxIds = $this->transportEntryBoxes();
        if ($boxIds) {
            if ($dryHold) {
                // 准备关联到当前订单的头程箱子是否已经关联到其他订单
                $box = InboundOrderBox::whereIn('id', $boxIds)
                    ->where('order_id', '!=', $this->id)
                    ->first();
                if ($box) {
                    throw new LogicException(Helper::trans('outbound-order.warehouse.entry-used'));
                }
                return;
            }

            // 释放所有已关联当前订单的的头程箱子
            $this->releaseEntryBox();
            // 关联指定头程箱子到当前订单
            $boxes = InboundOrderBox::whereIn('id', $boxIds)->get();
            foreach ($boxes as $box) {
                $box->holdOrder($this->id);
            }
        }
    }

    /**
     * 订单包含的分箱后的产品，产品总数
     * 被打印分箱单 接口调用， 只有批量中转 有打印分箱单功能
     * @return array
     */
    public function boxCommodityStorages()
    {
        $s = [];

        foreach ($this->boxes as $box) {
            $boxItem = [];
            $items = $box->items;
            foreach ($items as $item) {
                $deliveryItem = $item->orderItem();
                if (!isset($boxItem[$item->commodity_id])) {
                    $boxItem[$item->commodity_id] = [
                        "commodity" => $item->commodity,
                        "new_barcodes" => $deliveryItem && $deliveryItem->newBarcodes ? $deliveryItem->newBarcodes : [],
                        "sum" => $item->count,
                    ];
                    continue;
                }
                $boxItem[$item->commodity_id]["sum"] += $item->count;
            }
            $s[$box->id] = $boxItem;
        }

        return $s;
    }

    // 订单包含的产品、产品总数
    public function commodityStorages()
    {
        $s = [];
        $items = $this->items;
        foreach ($items as $item) {
            if (!isset($s[$item->commodity_id])) {
                $s[$item->commodity_id] = [
                    "commodity" => $item->commodity,
                    "sum" => $item->count,
                    "storages" => WarehouseStorage::getOrderedContainers(
                        $item->commodity_id,
                        $this->warehouse_id,
                        $this->is_transport,
                        $this->transportEntryBoxes(),
                        $this->canPrintBatchAt()
                    ),
                    "storageSum" => $item->commodity->warehouseMountedCountRealTime($this->warehouse_id),
                ];
                continue;
            }
            $s[$item->commodity_id]["sum"] += $item->count;
        }

        return $s;
    }

    public function transportEntryBoxes()
    {
        if (!$this->is_transport || !$this->transport_meta || !is_array($this->transport_meta)) {
            return [];
        }


        $boxIds = [];

        foreach ($this->transport_meta as $meta) {
            if (!isset($meta['boxes']) || !is_array($meta['boxes'])) {
                continue;
            }

            foreach ($meta['boxes'] as $box) {
                if (!in_array($box['box_id'], $boxIds)) {
                    $boxIds[] = $box['box_id'];
                }
            }
        }

        return $boxIds;
    }

    public function skus($insertBr = false, $brCount = 2, $withCount = false, $force = false, $forceInput = '')
    {
        $s = [];
        $items = $this->items;
        foreach ($items as $key => $item) {
            $sku = $item->commodity->SKU;
            if ($withCount) {
                $sku .= '*' . $item->count;
            }
            $s = Helper::appendStr($s, $key, $sku, $insertBr, $brCount);
        }
        return implode('', $s);
    }


    /**
     * 自动获取 label
     * @return bool
     * @throws LogicException
     */
    public function autoGetLable()
    {
        if (!$this->canGetLabel()) { // 如果是 三方上传，不需要获得 label ，直接返回
            return true;
        }

        try {
            // 去掉渠道显性判断 UPS_GRD 3. 是否自动获取 label 是
            // 去掉渠道显性判断 FedEx_GRD 4. 是否自动获取 label 是
            // 去掉渠道显性判断 FedEx_GRD_LARGE 3. 是否自动获取 label 是
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $this->getShippingChannel();
            if ($shippingChannel && $shippingChannel->isAutoGetLabel() && !$this->isCustomChannel()) { /** @phpstan-ignore-line */
                $this->getLabel();
                return true;
            } elseif ($this->isCustomChannel()) {
                $bool = $this->boxes->every(
                    function ($value, $key) {
                        return $value->tracking_no;
                    }
                );
                if ($bool) {
                    return true;
                }
            }
        } catch (LogicException $exception) {
            throw new LogicException(
                __(
                    "exceptions.label-error",
                    [
                        'message' => $exception->getMessage()
                    ]
                )
            );
        }

        return false;
    }


    /**
     * 三方上传的订单需要验证 label 是否上传
     * @return void
     * @throws LogicException
     */
    public function validateLable()
    {
        if ($this->order_type == self::TYPE_CUSTOMER_LABEL && strlen($this->label_image_url) < 1) {
            throw new LogicException(Helper::trans('outbound-order.label.upload-required', ['trackingNo' => $this->tracking_no]));
        }
    }


    // 检查 packing slip 是否都上传了
    public function checkPackingSlip()
    {
        try {
            if (is_null($this->shipping_channel_key)) { // note: 等价与原 Delivery 里面的 checkPackingSlip 函数
                throw new LogicException(Helper::trans("exceptions.shipping-channel-required"));
            }
            $this->checkShip();
            if ($this->isCustomChannel()) {
                $orderAmount = $this->price_table['sum'];
                $balance = $this->user->getUserForPanelForCurrency($this->currency)['balance'];
                MessageHelper::createOutboundOrderReadyShippedMessage($this->user_id, $this->getOrderId(), $orderAmount, $balance, $this->warehouse_id);
            }
        } catch (LogicException $exception) {
            throw new LogicException(Helper::trans('outbound-order.shipping.info-error', ['errorMessage' => $exception->getMessage()]));
        }
    }

    public function checkForcePackingSlip()
    {
        if (static::TYPE_VC === $this->order_type) {
            $errors = [];
            if (strlen($this->packing_slip_url) < 1) {
                $errors[] = Helper::trans("outbound-order.check-force-picking-slip.no-box-mark");
            }
            if (!empty($errors)) {
                $msg = join('; ', $errors);
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $msg
                ]));
            }
        }
    }


    public function calcBaseShippingCharge()
    {
        if ($this->isNotTransfer()) {
            throw new \LogicException(Helper::trans('outbound-order.transfer.cannot-calculate-fee'));
        }
        $channel = $this->getShippingChannel();
        if (!$channel) {
            return null;
        }

        // PAC_SS 渠道需要自行填写运费，不需要计算
        if ($this->isUserDefinedChannelOrder()) {
            return null;
        }

        try {
            $updateBoxes = [];
            foreach ($this->boxes as $box) {
                $order = new TransferOrderDeliveryBoxShippingAdapter($box, $channel);

                $charge = $channel->getShippingPrice($order);

                Helper::WriteLog('zipto_charging', $channel->getChargeable());

                $box->base_shipping_charge = $charge;

                for ($i = 0; $i <= count($updateBoxes) + 1; $i++) {
                    if (!isset($updateBoxes[$i][0])) {
                        $updateBoxes[][] = $box;
                        break;
                    }

                    if ($updateBoxes[$i][0]->base_shipping_charge == $box->base_shipping_charge) {
                        $updateBoxes[$i][] = $box;
                        break;
                    }
                }
            }

            // 如果box更新的数据都一样的话，就做一个批量更新
            foreach ($updateBoxes as $updateBox) {
                OutboundOrderBox::whereIn('id', array_column($updateBox, 'id'))->update(
                    [
                        'base_shipping_charge' => array_first($updateBox)->base_shipping_charge,
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new LogicException(Helper::trans("exceptions.common.message", [
                'message' => $e->getMessage()
            ]));
        }
    }

    public function setBillThirdPartyInOrder($custom)
    {
        if (isset($custom['bill_third_party_account'])) {
            $this->bill_third_party_account = $custom['bill_third_party_account'];
        }
        if (isset($custom['bill_third_party_postal_code'])) {
            $this->bill_third_party_postal_code = $custom['bill_third_party_postal_code'];
        }
    }

    public function createBillToThirdOrderFromData(array $data)
    {
        $addressData = isset($data['ship_to']) ? $data['ship_to'] : null;

        $this->ship_from = $data['ship_from'];
        $this->reference_1 = $data['reference_1'];
        $this->reference_2 = $data['reference_2'];
        $this->shipping_channel_key = $data['shipping_channel_key'];
        $this->packing_slip_url = isset($data['packing_slip_url']) && $data['packing_slip_url'] ? $data['packing_slip_url'] : $this->packing_slip_url;
        $this->packing_list_url = isset($data['packing_list_url']) && $data['packing_list_url'] ? $data['packing_list_url'] : $this->packing_list_url;
        $this->invoice_url = isset($data['invoice_url']) && $data['invoice_url'] ? $data['invoice_url'] : $this->invoice_url;
        $this->other_url = isset($data['other_url']) && $data['other_url'] ? $data['other_url'] : $this->other_url;
        if (isset($data['erp_name'])) {
            $this->erp_name = $data['erp_name'];
        }
        if (isset($data['erp_order_id'])) {
            $this->erp_order_id = $data['erp_order_id'];
        }
        if (isset($data['package_type']) && OutboundOrder::isValidPackageTypes($data['package_type'])) {
            $this->package_type = $data['package_type'];
        } elseif (isset($data['package_type']) && !OutboundOrder::isValidPackageTypes($data['package_type'])) {
            throw new LogicException(Helper::trans('outbound-order.package.unsupported-type', ['packageType' => $data['package_type']]));
        } elseif (isset($data['package_type']) && is_null($data['package_type'])) {
            $this->package_type = $data['package_type'];
        }

        $this->save();

        // 地址信息
        if ($addressData) {
            if ($this->shipTo) {
                $this->shipTo->update($addressData);
            } else {
                $deliveryAddress = new OrderAddress($addressData);
                $this->shipTo()->save($deliveryAddress);
            }
        }
        $items = $data['items'];

        // 每个货物的数量都必须大于0
        $itemsCount = collect($items)->every(
            function ($value, $key) {
                return is_numeric($value['count']) && $value['count'] > 0;
            }
        );

        if (count($items) == 0 || !$itemsCount) {
            throw new LogicException(
                __(
                    "exceptions.item-required-for",
                    [
                        'key' => 'Order'
                    ]
                )
            );
        }

        // 发货信息中包含的货物
        foreach ($items as $item) {
            $commodity = Commodity::query()
                ->withoutDisabled()
                ->where('id', $item['id'])
                ->where('user_id', \auth()->id())
                ->first();

            if (!$commodity) {
                throw new LogicException(Helper::trans('outbound-order.product.not-exist', ['productId' => $item['id']]));
            }

            $orderItem = new OrderItem(
                [
                    'commodity_id' => $item['id'],
                    'count' => $item['count']
                ]
            );
            $this->items()->save($orderItem);
        }
    }

    public function createCustomerLabelOrderFromData(array $data)
    {
        // 从数组中获取参数
        $items = $data['items'] ?? [];
        $tracking_no = $data['tracking_no'] ?? null;
        $label_image_url = $data['label_image_url'] ?? null;
        $label_image_base64 = $data['label_image_base64'] ?? null;
        $package_type = $data['package_type'] ?? null;
        $packingSlipB64 = $data['packing_slip_base64'] ?? null;
        $reference_1 = $data['reference_1'] ?? null;
        $packingSlipUrl = $data['packing_slip_url'] ?? null;
        $packingListUrl = $data['packing_list_url'] ?? null;
        $invoiceUrl = $data['invoice_url'] ?? null;
        $otherUrl = $data['other_url'] ?? null;
        if (isset($data['erp_name'])) {
            $this->erp_name = $data['erp_name'];
        }
        if (isset($data['erp_order_id'])) {
            $this->erp_order_id = $data['erp_order_id'];
        }
        $this->reference_1 = $reference_1;
        $this->save();

        $year = date('Y');
        $month = date('m');

        if ($packingSlipB64) {
            $key = "packing-slips/{$year}/{$month}/" . Helper::createUuid();
            $this->packing_slip_url = Helper::uploadBase64Image($packingSlipB64, $key);
            $this->save();
        }
        if ($packingSlipUrl) {
            $this->packing_slip_url = $packingSlipUrl;
            $this->save();
        }
        if ($packingListUrl) {
            $this->packing_list_url = $packingListUrl;
            $this->save();
        }
        if ($invoiceUrl) {
            $this->invoice_url = $invoiceUrl;
            $this->save();
        }
        if ($otherUrl) {
            $this->other_url = $otherUrl;
            $this->save();
        }

        $mergeItems = [];
        $itemsCount = 0;
        foreach ($items as $item) {
            if (!is_numeric($item['count']) || $item['count'] <= 0) {
                // 每个货物的数量都必须大于0
                $itemsCount = null;
                break;
            }
            // 合并相同ID的 Item
            if (isset($mergeItems[$item['id']])) {
                $mergeItems[$item['id']]['count'] += $item['count'];
            } else {
                $mergeItems[$item['id']] = $item;
            }
            $itemsCount += $item['count'];
        }
        $mergedItems = array_values($mergeItems);

        if (count($mergedItems) == 0 || !$itemsCount) {
            throw new LogicException(
                __(
                    "exceptions.item-required-for",
                    [
                        'key' => 'Order'
                    ]
                )
            );
        }

        if (!$tracking_no) {
            throw new LogicException(
                __(
                    "exceptions.tracking-required-for",
                    [
                        'key' => 'Order'
                    ]
                )
            );
        }

        // 创建时跟踪号重复则弹框提醒
        $existsTracking = OutboundOrder::query()
            ->where('tracking_no', $tracking_no)
            ->where('id', '!=', $this->id)
            ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
            ->exists();

        if ($existsTracking) {
            throw new LogicException(Helper::trans("exceptions.tracking-repeat", [
                'key' => 'Order'
            ]));
        }

        // 如果没有传 label
        if (!$label_image_url && !$label_image_base64) {
            throw new LogicException(
                __(
                    "exceptions.label-required",
                    [
                        'key' => 'Order'
                    ]
                )
            );
        }

        // 订单物品
        foreach ($mergedItems as $item) {
            $commodity = Commodity::query()
                ->withoutDisabled()
                ->where('id', $item['id'])
                ->where('user_id', \auth()->id())
                ->first();

            if (!$commodity) {
                throw new LogicException(
                    Helper::trans('outbound-order.product.not-exist', ['productId' => $item['id']]),
                    TemuController::TEMU_COMMODITY_EMPTY_EXCEPTION_CODE
                );
            }

            $orderItem = new OrderItem(
                [
                    'commodity_id' => $item['id'],
                    'count' => $item['count']
                ]
            );
            $this->items()->save($orderItem);
        }

        // 检验 tracking_no 的格式
        Validator::make(
            ['tracking_number' => $tracking_no],
            GeneralParameterValidationParams::validateTrackingNumber()['rule'],
            GeneralParameterValidationParams::validateTrackingNumber()['message']
        )->validate();
        $this->tracking_no = Helper::removeBlank($tracking_no);

        // 包材选项：
        if ($package_type && !OutboundOrder::isValidPackageTypes($package_type)) {
            throw new LogicException(Helper::trans('outbound-order.package.unsupported-type', ['packageType' => $package_type]));
        } elseif ($package_type && OutboundOrder::isValidPackageTypes($package_type)) {
            $this->package_type = $package_type;
        } elseif (is_null($package_type)) {
            $this->package_type = $package_type;
        }

        // 处理标签图片
        $processedLabelImageUrl = $label_image_url;

        // 构造 label_md5 信息并保存
        $labelInfo = [
            'tracking_no' => $this->tracking_no,             // 追踪号
            'reference_1' => $this->reference_1,             // 参考号1
            'reference_2' => $this->reference_2,             // 参考号2
            'ref_no'      => $this->ref_no,                  // 只有 temu 创建的时候有值
            'items'       => $this->itemsBarcodeCountDesc(), // 条码1 * 数量&条码2 * 数量 拼接字符串
        ];

        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->orderId);
        $this->label_md5 = $labelMd5Suffix;
        $this->save();

        // 如果传递的 label_image_url 存在， 那么则直接使用
        if ($label_image_url) {
            // 请求文件内容
            $base64Data = Helper::curl($label_image_url, false, false, true);
            if ($base64Data === false) {
                // @codingStandardsIgnoreLine
                Services\Internal\Notify\Feishu::sendNotifyText('label_image_url 下载失败，原地址' . $label_image_url, Feishu::LEVEL_INFO, [
                    Feishu::TAG_TIMEOUT
                ]);
                throw new LogicException(Helper::trans('outbound-order.label.download-failed', ['imageUrl' => $label_image_url]));
            }
            $base64Data = base64_encode($base64Data);
            Helper::writeLog('v2-label-pdf-submit', $label_image_url);
            Helper::writeLog('v2-label-pdf-submit', $base64Data);
            // 查看文件类型，
            $extension = Helper::getBase64Extension($base64Data);
            if (!in_array($extension, ['png', 'jpg', 'pdf'])) {
                throw new LogicException(Helper::trans('outbound-order.label.unsupported-file-type', ['extension' => $extension]));
            }

            try {
                if (in_array($extension, ['png', 'jpg'])) {
                    // 因为平台自提订单打水印的时候文件服务会自动转 PDF，所以创建订单时不再需要转为 PDF @wangdeer @nn6v6nn 2025-07-10 讨论
                    // 如果传递的是图片，那么直接存储
                    $pdfPath = $base64Data;
                    $aliPath = 'label-of-images/' . date('Y/m') . '/label-of-images-' . $labelMd5Suffix . '.png';
                    $processedLabelImageUrl = Helper::uploadOss($pdfPath, $aliPath, 'image/png', true);
                    Helper::writeLog('debug', $processedLabelImageUrl);
                } else {
                    // 如果是pdf 那么则直接存储
                    $pdfPath = $base64Data;
                    $aliPath = 'label-of-pdfs/' . date('Y/m') . '/label-of-pdfs-' . $labelMd5Suffix . '.pdf';
                    $processedLabelImageUrl = Helper::uploadOss($pdfPath, $aliPath, 'application/pdf', true);
                    Helper::writeLog('debug', $processedLabelImageUrl);
                }
            } catch (LogicException $e) {
                Services\Internal\Notify\Feishu::sendNotifyText("failed " . str_limit($e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_EXCEPTION
                ]);
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $e->getMessage()
                ]));
            } catch (\Exception $e) {
                // @codingStandardsIgnoreLine
                Log::info("label 处理失败:", [$e->getMessage()]);
                Services\Internal\Notify\Feishu::sendNotifyText(str_limit("orderId:{$this->orderId}--" . $e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                    Feishu::TAG_EXCEPTION
                ]);
                throw new LogicException(Helper::trans('outbound-order.label.process-error'));
            }
        }

        if ($label_image_base64) {
            $extension = Helper::getBase64Extension($label_image_base64);
            $key = "label-of-images/{$year}/{$month}/" . $labelMd5Suffix . '.' . $extension;
            $processedLabelImageUrl = Helper::uploadBase64Image($label_image_base64, $key);

            // 因为平台自提订单打水印的时候文件服务会自动转 PDF，所以创建订单时不再需要转为 PDF @wangdeer @nn6v6nn 2025-07-10 讨论
        }

        // 保存 label_change_logs
        $this->labelChangeLogs()->create([
            'change_type'     => 'getlabel',
            'label_image_url' => $processedLabelImageUrl,
            'label_md5'       => $this->label_md5,
        ]);

        $this->label_image_url = $processedLabelImageUrl;
        $this->save();
    }

    public function createOrderFromData($commodities, $boxes, $formData, $isTransport = false)
    {
        if (!isset($formData)) {
            throw new LogicException(
                __(
                    "exceptions.delivery-shipto-error",
                    [
                        'index' => 1,
                    ]
                )
            );
        }

        $addressData = isset($formData['consigneeAddress']) ? $formData['consigneeAddress'] : null;
        unset($formData['consigneeAddress']);

        if (!$isTransport) {
            $items = $commodities;
        } elseif (isset($boxes)) {
            $items = [];
            foreach ($boxes as $box) {
                $box = InboundOrderBox::find($box['box_id']);
                if (!$box->validateTransport($box['items'], true)) {
                    throw new LogicException(Helper::trans('outbound-order.bulk.invalid-box-params'));
                }

                foreach ($box['items'] as $item) {
                    if (!isset($items[$item['commodity_id']])) {
                        $items[$item['commodity_id']] = [
                            'id' => $item['commodity_id'],
                            'count' => 0
                        ];
                    }
                    $items[$item['commodity_id']]['count'] += $item['count'];
                }
            }
        } else {
            throw new LogicException(Helper::trans('outbound-order.bulk.invalid-transport-params'));
        }

        // 发货信息
        foreach ($formData as $key => $value) {
            if (in_array($key, ['consigneeAddress', 'warehouseId'])) {
                continue;
            }
            $this->$key = $value;
        }
        $this->save();


        // 地址信息
        if ($addressData) {
            if ($this->shipTo) {
                $this->shipTo->update($addressData);
            } else {
                $this->shipTo()->save(new OrderAddress($addressData));
            }
        }

        if (count($items) == 0) {
            throw new LogicException(
                __(
                    "exceptions.delivery-items-error",
                    [
                        'index' => 1
                    ]
                )
            );
        }

        // 发货信息中包含的货物
        foreach ($items as $item) {
            $validateMessages = [
                'count.integer' => Helper::trans("outbound-order.delivery-items.count-must-integer"),
                'count.gte' => Helper::trans("outbound-order.delivery-items.count-must-integer"),
            ];
            Validator::make(
                $item,
                ['count' => 'integer|gte:1'],
                $validateMessages
            )->validate();

            $orderItem = new OrderItem(
                [
                    'commodity_id' => $item['id'],
                    'count' => $item['count']
                ]
            );
            $this->items()->save($orderItem);

            if (isset($item['newBarcodes'])) {
                // 移除掉空的条码 和 数量
                $item['newBarcodes'] = array_filter($item['newBarcodes'], function ($newBarcode) {
                    return !empty($newBarcode['new_barcode']) && !empty($newBarcode['count']);
                });
                $sumNewBarcodes = array_sum(array_column($item['newBarcodes'], 'count'));
                if (count($item['newBarcodes']) > 0 && $sumNewBarcodes != $item['count']) {
                    throw new LogicException(Helper::trans('outbound-order.barcode.count-mismatch', ['newBarcodeCount' => $sumNewBarcodes, 'itemCount' => $item['count']]));
                }
                foreach ($item['newBarcodes'] as $newBarcode) {
                    // 验证新条码，与系统中输入条码规则一致
                    $this->validate($newBarcode, ['new_barcode' => 'letters|min:5|max:35', 'count' => 'gte:1']);

                    $orderItem->newBarcodes()->save(new OutboundOrderItemNewBarcode([
                        'new_barcode' => $newBarcode['new_barcode'],
                        'count' => $newBarcode['count'],
                    ]));
                }
            }
        }

        if ($isTransport) {
            foreach ($boxes as $box) {
                // 发货信息分箱
                $newBox = new OutboundOrderBox();
                $newBox->type = 'box';
                $this->boxes()->save($newBox);

                // 发货信息分箱包含的货物
                // boxes: [{"items": [{"commodity_id": 1, "count": 1}]}]
                foreach ($box["items"] as $item) {
                    $boxItem = new OutboundOrderBoxItem();
                    $boxItem->commodity_id = $item['commodity_id'];
                    $boxItem->count = $item['count'];
                    $newBox->items()->save($boxItem);
                }
            }
        }
    }

    public function autoSetTray()
    {
        $trayCount = 0;
        //如果渠道是卡车自动计算托盘数量  大箱每20箱装一个托盘 中箱30个装一个托盘
        $bigBox = 0;
        $middleBox = 0;

        if ($bigBox == 0) { /** @phpstan-ignore-line */
            $trayCount = ceil($middleBox / 30);
        } else {
            $trayCount = ceil($middleBox / 20);
        }

        $this->meta = array_merge($this->meta ?? [], ['tray_count' => $trayCount]);
        $this->save();
    }

    public function checkSubBox()
    {
        $state = $this->state;
        $count = $this->boxes->count();

        if ($state == static::STATE_WAITING_FOR_CONFIRM_SUB_BOX && $count == 0) {
            $this->runEvent('revert_sub_box');
        }
    }

    public function subBoxes()
    {
        $packages = [];
        $packingMaterialList = PackingMaterial::query()
            ->where('currency', $this->currency)
            ->get()
            ->keyBy('id');

        foreach ($packingMaterialList as $package) {
            $width = floor($package->width);
            $height = floor($package->height);
            $length = floor($package->length);
            $volume = sprintf("%.2f", $width * $height * $length);
            $packages[$volume]['volume'] = $volume;
            $packages[$volume]['width'] = $width;
            $packages[$volume]['height'] = $height;
            $packages[$volume]['length'] = $length;
            $packages[$volume]['weight'] = $package->weight;
            $packages[$volume]['id'] = $package->id;
        }
        krsort($packages); // 箱子体积按从大到小排序

        try {
            DB::transaction(
                function () use ($packages, $packingMaterialList) {
                    $rows = [];
                    OutboundOrderTempItem::where('order_id', $this->id)->delete();
                    OutboundOrderTempBox::where('order_id', $this->id)->delete();

                    // 优化：使用 eager loading 预加载商品关联，避免 N+1 查询
                    $items = $this->items()->with('commodity')->get();

                    foreach ($items as $item) {
                        //计算商品总体积
                        $row['commodity_id'] = $item->commodity->id;
                        $row['order_id'] = $this->id;
                        $row['count'] = $item->count;
                        $row['weight'] = $item->getWeightAttribute();
                        $row['height'] = $item->height;
                        $row['width'] = $item->width;
                        $row['length'] = $item->length;
                        $row['volume'] = sprintf("%.2f", $row['length'] * $row['width'] * $row['height'] * $row['count']); //总体积
                        $row['id'] = SnowflakeService::getInstance()->snowflake->id();
                        $rows[] = $row;
                    }
                    OutboundOrderTempItem::insert($rows);  // 建立临时分箱产品数据

                    $this->autoSubbox($packages, 'large');

                    OutboundOrderTempBox::where('order_id', $this->id)->chunk(
                        100,
                        function ($boxes) use ($packingMaterialList) {
                            foreach ($boxes as $box) {
                                $meta = json_decode($box->meta);

                                $weight = 0;
                                foreach ($meta as $val) {
                                    $weight = $weight + $val->weight;
                                }

                                // 优化：使用预加载的包材信息，避免查询数据库
                                $package = $packingMaterialList[$box->packing_material_id] ?? null;
                                if (isset($package)) {
                                    $packageWeight = $weight + $package->weight;
                                    $packing_material_id = $package->id;
                                } else {
                                    $packageWeight = $weight;
                                    $packing_material_id = null;
                                }
                                $box = new OutboundOrderBox([
                                    'order_id' => $this->id,
                                    'packing_material_id' => $packing_material_id,
                                    'type' => 'box',
                                    'weight' => $packageWeight,
                                ]);
                                $box->save();
                                foreach ($meta as $val) {
                                    $box->items()->create([
                                        'commodity_id' => $val->commodity_id,
                                        'count' => $val->count,
                                    ]);
                                }
                            }
                        }
                    );
                    OutboundOrderTempItem::where('order_id', $this->id)->delete();
                    OutboundOrderTempBox::where('order_id', $this->id)->delete();
                }
            );
            if (in_array($this->order_type, OutboundOrder::typesForScan())) {
                if ($this->boxes->count() > 0) {
                    throw new LogicException(Helper::trans('outbound-order.box.single-box-only'));
                }
            }
        } catch (Exception $exception) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $exception->getMessage());
            OutboundOrderTempItem::where('order_id', $this->id)->delete();
            OutboundOrderTempBox::where('order_id', $this->id)->delete();
        } catch (\Error $error) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $error->getMessage());
            OutboundOrderTempItem::where('order_id', $this->id)->delete();
            OutboundOrderTempBox::where('order_id', $this->id)->delete();
        }
    }

    /**
     * 自动分箱入口
     *
     * @param array $packages 包材列表
     * @param string $type 箱子类型
     */
    public function autoSubbox($packages, $type)
    {
        // 优化：直接查询一次，后续使用内存中的数据
        $commodities = OutboundOrderTempItem::query()
            ->where('order_id', $this->id)
            ->where('count', '>', 0)
            ->orderBy('volume', 'desc')
            ->get()
            ->toArray();
        if (count($commodities) == 0) {
            return;
        }
        // 优化：将产品数据查询出来备用
        $commodityList = Commodity::query()
            ->whereIn('id', collect($commodities)->pluck('commodity_id')->unique()->toArray())
            ->get()
            ->keyBy('id');
        $this->fillboexes($packages, $type, $this->sub_box_type, $commodityList);
    }

    /**
     * 核心填充算法
     * 优化：缓存箱子查询结果
     *
     * @param array $packages 包材列表
     * @param string $type 箱子类型
     * @param int $sub_box_type 分箱类型
     * @param mixed|Commodity[] $commodityList 涉及到的商品数据
     */
    public function fillboexes($packages, $type, $sub_box_type, $commodityList)
    {
        $commodities = OutboundOrderTempItem::query()
            ->where('order_id', $this->id)
            ->where('count', '>', 0)
            ->orderBy('volume', 'desc')
            ->get()
            ->toArray();

        if (!empty($commodities)) {
            $flag = 0;

            // 优化：缓存未分完的箱子，避免重复查询
            $unfilledBox = null;

            foreach ($commodities as $key => $commodity) {
                if ($commodity['count'] == 0) {
                    continue;
                }

                $number = $this->calFillNumber($packages, $commodity, count($commodities), $type);

                if (!isset($number['total_number'])) {
                    $number['total_number'] = 0;
                }

                //如果箱子尺寸小于商品尺寸 则建立无箱容器
                if ($number['total_number'] == 0) {
                    $count = $commodity['count'];
                    $boxes = [];
                    for ($i = 1; $i <= $count; $i++) {
                        $meta = [];
                        $box = [];
                        $box['order_id'] = $commodity['order_id'];
                        $box['packing_material_id'] = 0;

                        $meta[] = [
                            'commodity_id' => $commodity['commodity_id'],
                            'count' => 1,
                            'weight' => round($commodity['weight'], 2)
                        ];
                        $box['meta'] = json_encode($meta);

                        $box['height'] = 0;
                        $box['weight'] = 0;
                        $box['used'] = 0;
                        $box['status'] = 1;
                        $box['id'] = SnowflakeService::getInstance()->snowflake->id();
                        $boxes[] = $box;

                        $commodity['count'] = $commodity['count'] - 1;
                    }
                    OutboundOrderTempBox::insert($boxes);
                    OutboundOrderTempItem::where('id', $commodity['id'])
                        ->update(['count' => $commodity['count']]);
                    continue;
                }

                // 优化：使用缓存的未分完箱子，避免重复查询
                /** @psalm-suppress all */
                if (!$unfilledBox) {  /** @phpstan-ignore-line */
                    //查找是否有未分完的箱子 如果没有则新开一个箱子
                    $unfilledBox = OutboundOrderTempBox::where('status', 0)->where('order_id', $this->id)->first();
                }

                /** @psalm-suppress all */
                if (!$unfilledBox) {
                    $meta = [];
                    // 新开一个箱子
                    $box = [];
                    $box['order_id'] = $commodity['order_id'];
                    $box['packing_material_id'] = $number['package_id'];

                    $count = $commodity['count'] > $number['total_number'] ? $number['total_number'] : $commodity['count'];

                    $meta[] = [
                        'commodity_id' => $commodity['commodity_id'],
                        'count' => $count,
                        'weight' => round($count * $commodity['weight'], 2)
                    ];

                    $box['meta'] = json_encode($meta);
                    $box['height'] = $number['left_height'];
                    $box['weight'] = 0;
                    $box['used'] = $number['used'];
                    // $box['status'] = $box['used'] > 80 ? 1 : 0;
                    $box['box_number'] = $number['total_number'] - $count;

                    if ($type == 'large') {
                        $box['status'] = $box['box_number'] == 0 && $box['used'] > 80 ? 1 : 0;
                    } else {
                        $box['status'] = 1;
                    }

                    $box['commodity_id'] = $commodity['commodity_id'];

                    //创建临时箱子
                    OutboundOrderTempBox::create($box);
                    //扣除已分箱的数量

                    OutboundOrderTempItem::where('id', $commodity['id'])->update(['count' => $commodity['count'] - $count]);

                    // 优化：清除缓存的箱子，在循环开始重新查询新的可用箱子
                    $unfilledBox = null;
                    break;
                } else {
                    if ($unfilledBox->box_number > 0 && $sub_box_type == 1) {
                        $boxItem = $commodityList[$unfilledBox->commodity_id];
//                        $boxItem = Commodity::find($unfilledBox->commodity_id);
                        $remainingCommodites = OutboundOrderTempItem::where('order_id', $this->id)
                            ->where('count', '>', 0)
                            ->orderBy('volume', 'asc')
                            ->get()
                            ->toArray();

                        foreach ($remainingCommodites as $item) {
                            $result = $this->calculatecBoxSize($boxItem, $item);
                            if ($result) {
                                $itemNumber = min($unfilledBox->box_number, $item['count']);
                                $unfilledBox->box_number = $unfilledBox->box_number - $itemNumber;
                                $boxMeta = json_decode($unfilledBox->meta);

                                $boxMeta[] = [
                                    'commodity_id' => $item['commodity_id'],
                                    'count' => $itemNumber,
                                    'weight' => round($itemNumber * $item['weight'], 2)
                                ];

                                $unfilledBox->meta = json_encode($boxMeta);
                                $unfilledBox->status = $unfilledBox->box_number == 0 ? 1 : 0;
                                $unfilledBox->save();

                                OutboundOrderTempItem::where('id', $item['id'])->update(['count' => $item['count'] - $itemNumber]);
                            }

                            if ($unfilledBox->status == 1) {
                                $flag = 0;
                                break;
                            }
                        }
                    }

                    //如果箱子是大箱子并且空间已经用完则删除箱子重新分箱
                    /** @psalm-suppress all */
                    if ($unfilledBox && $unfilledBox->packing_material_id == 3 && $unfilledBox->status == 0) {  /** @phpstan-ignore-line */
                        $boxMeta = json_decode($unfilledBox->meta);

                        foreach ($boxMeta as $bm) {
                            $bTempItem = OutboundOrderTempItem::where('order_id', $this->id)
                                ->where('commodity_id', $bm->commodity_id)->first();
                            if ($bTempItem) {
                                $bTempItem->count = $bTempItem->count + $bm->count;
                                $bTempItem->save();
                            }
                        }

                        $unfilledBox->delete();
                        $flag = 1;
                        $unfilledBox = null; // 清除缓存
                        break;
                    /** @psalm-suppress all */
                    } elseif ($unfilledBox) {  /** @phpstan-ignore-line */
                        $unfilledBox->status = 1;
                        $unfilledBox->save();
                        $flag = 0;
                        $unfilledBox = null; // 清除缓存
                        break;
                    }
                }
            }

            if ($flag) {
                $this->fillboexes($packages, 'medium', $sub_box_type, $commodityList);
            } else {
                $this->fillboexes($packages, 'large', $sub_box_type, $commodityList);
            }
        }
    }

    public function calculatecBoxSize($boxItem, $item)
    {
        if (
            $boxItem->width >= $item['width']
            && $boxItem->length >= $item['length']
            && $boxItem->height >= $item['height']
        ) {
            return 1;
        }
        return 0;
    }

    // 包材、商品、商品总数、箱子类型
    public function calFillNumber($packages, $item, $count, $type = 'large')
    {
        switch ($type) {
            case 'large':
                rsort($packages);
                $package = $packages[0];
                break;
            case 'medium':
                rsort($packages);
                $package = $packages[1];
                break;
            case 'custom':
                $package = $packages;
                break;
        }

        //6种方式试装 计算出最大装箱数
        $boxWidth = $package['width'];
        $boxHeight = $package['height'];
        $boxLength = $package['length'];

        $numbers = [];
        $numberArr = [];
        $heightArr = [];

        //方案1
        $widthNumber = intval($boxWidth / $item['width']);
        $heightNumber = intval($boxHeight / $item['height']);
        $lengthNumber = intval($boxLength / $item['length']);

        $leftHeight = $boxHeight - $item['height'] * $heightNumber;

        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;
            $row['left_height'] = $leftHeight;

            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 1;
            $numbers[] = $row;
        }


        //方案2
        $widthNumber = intval($boxWidth / $item['width']);
        $heightNumber = intval($boxHeight / $item['length']);
        $lengthNumber = intval($boxLength / $item['height']);
        $leftHeight = $boxHeight - $item['length'] * $heightNumber;
        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['left_height'] = $leftHeight;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;
            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 2;
            $numbers[] = $row;
        }

        //方案3
        $widthNumber = intval($boxWidth / $item['height']);
        $heightNumber = intval($boxHeight / $item['width']);
        $lengthNumber = intval($boxLength / $item['length']);
        $leftHeight = $boxHeight - $item['width'] * $heightNumber;

        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['left_height'] = $leftHeight;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;
            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 3;
            $numbers[] = $row;
        }

        //方案4
        $widthNumber = intval($boxWidth / $item['height']);
        $heightNumber = intval($boxHeight / $item['length']);
        $lengthNumber = intval($boxLength / $item['width']);
        $leftHeight = $boxHeight - $item['length'] * $heightNumber;

        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['left_height'] = $leftHeight;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;

            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 4;
            $numbers[] = $row;
        }

        //方案5
        $widthNumber = intval($boxWidth / $item['length']);
        $heightNumber = intval($boxHeight / $item['height']);
        $lengthNumber = intval($boxLength / $item['width']);
        $leftHeight = $boxHeight - $item['height'] * $heightNumber;

        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['left_height'] = $leftHeight;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;
            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 5;
            $numbers[] = $row;
        }

        //方案6
        $widthNumber = intval($boxWidth / $item['length']);
        $heightNumber = intval($boxHeight / $item['width']);
        $lengthNumber = intval($boxLength / $item['height']);
        $leftHeight = $boxHeight - $item['width'] * $heightNumber;

        if ($leftHeight >= 0) {
            $totalNumer = $widthNumber * $heightNumber * $lengthNumber;
            $heightArr[] = $leftHeight;
            $numberArr[] = $totalNumer;
            $row['left_height'] = $leftHeight;
            $row['total_number'] = $totalNumer;
            $total = $totalNumer >= $item['count'] ? $item['count'] : $totalNumer;
            $row['volume'] = sprintf("%.2f", $item['width'] * $item['height'] * $item['length'] * $total);
            $row['type'] = 6;
            $numbers[] = $row;
        }

        array_multisort($numberArr, SORT_DESC, $heightArr, SORT_DESC, $numbers);
        if (!isset($numbers[0])) {
            $vol = 0;
        } else {
            $vol = $numbers[0]['volume'];
        }

        if ($type == 'medium' && !isset($numbers[0])) {
            $arr['left_height'] = 0;
            $arr['total_number'] = 0;
            $arr['volume'] = 0;
            $arr['type'] = 0;
            return $arr;
        }

        $used = sprintf("%.2f", $vol / $package['volume']) * 100;
        $numbers[0]['used'] = $used;
        $numbers[0]['package_id'] = $package['id'];

        // 如果只有一个商品并占用率不足80 则换中箱子
        if ($count == 1 && $type == 'large') {
            if ($used < 80) {
                return $this->calFillNumber($packages, $item, $count, 'medium');
            }
            return $numbers[0];
        } else {
            return $numbers[0]; //最大装箱数
        }
    }

    /**
     * 扫描出库时转换订单渠道
     */
    public function shippingChannelTransform($scanParams)
    {
        $result = [
            'origin_shipping_channel' => $this->shipping_channel_key, // 订单渠道
            'charge_shipping_channel' => '', // 计费渠道
            'transformed' => false,
            'transform_reason' => '', //转换原因
            'charge_weight' => $scanParams['weight'],
        ];

        $channel = ShippingChannel::get(
            $this->shipping_channel_key,
            $this->user_id,
            $this->warehouse_id
        );

        // 测试是否符合渠道要求
        try {
            $this->validateShippingChannel(true, $scanParams);
        } catch (\Exception $e) {
            if (!$channel->canTransformPackage()) {
                throw new LogicException(Helper::trans('outbound-order.channel.validation-error', ['errorMessage' => $e->getMessage()]));
            }
            // 标记转换原因
            $result['transform_reason'] = $e->getMessage();
            // 如果当前渠道是大包，则转小包
            if ($channel->isPlusPackage()) {
                $this->shipping_channel_key = $channel->transform2NormalPackage();
            } else {
                $this->shipping_channel_key = $channel->transform2PlusPackage();
            }
            $channel = ShippingChannel::get(
                $this->shipping_channel_key,
                $this->user_id,
                $this->warehouse_id
            );
            try {
                $this->validateShippingChannel(true, $scanParams);
                $result['transformed'] = true;
            } catch (\Exception $e) {
                throw new LogicException(Helper::trans('outbound-order.channel.conversion-failed', ['targetChannel' => $this->shipping_channel_key, 'errorMessage' => $e->getMessage()]));
            }
        }

        $result['charge_shipping_channel'] = $this->shipping_channel_key;

        return $result;
    }

    /*** 是否自提 */
    public function isCustomChannel(): bool
    {
        return $this->custom_channel == 1;
    }

    /**
     * 检查订单的商品是否都已经完成分箱
     * @return true
     * @throws LogicException
     */
    public function subBoxFulfilled()
    {
        $items = $this->items;
        $boxes = $this->boxes;

        foreach ($items as $item) {
            $totalCount = $item->count;
            $boxCount = 0;

            foreach ($boxes as $box) {
                foreach ($box->items as $boxItem) {
                    if ($boxItem->commodity_id == $item->commodity_id) {
                        $boxCount += $boxItem->count;
                    }
                }
            }

            if ($totalCount != $boxCount) {
                throw new LogicException(Helper::trans('outbound-order.boxing.quantity-mismatch', ['sku' => $item->commodity->SKU, 'totalCount' => $totalCount, 'boxCount' => $boxCount]));
            }
        }

        return true;
    }

    /**
     * 重置所有箱子的基础运费
     * @throws LogicException
     */
    public function resetBaseShippingCharge()
    {
        foreach ($this->boxes as $box) {
            try {
                $box->base_shipping_charge = null;
                $box->base_shipping_additional_charge = null;
                $box->save();
            } catch (\Exception $e) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $e->getMessage()
                ]));
            }
        }
    }

    /**
     * 分批次获取箱子的items并回填到箱子中
     * @param int $batchNum 每批次处理的数量
     */
    public function boxesItemsBatch($batchNum = 500)
    {
        // 拿取所有箱子id
        $boxIds = $this->boxes->pluck('id')->toArray();

        // 分页查找items，并且回填到箱子内的items字段
        if (count($boxIds) <= $batchNum) {
            $boxItems = OutboundOrderBoxItem::query()->whereIn('box_id', $boxIds)->get();
        } else {
            // 切割 $boxIds，分为500个一组，多次查询 boxitem表
            $boxItems = collect([]);
            $boxIds = array_chunk($boxIds, $batchNum);
            foreach ($boxIds as $boxId) {
                $boxItems = $boxItems->merge(OutboundOrderBoxItem::query()->whereIn('box_id', $boxId)->get());
            }
        }

        $boxItems = $boxItems->groupBy('box_id')->all();
        $this->boxes->each(function ($box) use ($boxItems) {
            $box->items = $boxItems[$box->id];
        });
    }

    public function getPackingSlipUrlAttribute($packingSlipUrl): ?string
    {
        return Helper::ossUrl($packingSlipUrl);
    }

    public function setPackingSlipUrlAttribute($packingSlipUrl): void
    {
        $this->attributes['packing_slip_url'] = Helper::ossPath($packingSlipUrl);
    }

    public function getBillOfLandingAttribute($billOfLanding): ?string
    {
        return Helper::ossUrl($billOfLanding);
    }

    public function setBillOfLandingAttribute($billOfLanding): void
    {
        $this->attributes['bill_of_landing'] = Helper::ossPath($billOfLanding);
    }

    public function getPackingListUrlAttribute($packingListUrl): ?string
    {
        return Helper::ossUrl($packingListUrl);
    }

    public function setPackingListUrlAttribute($packingListUrl): void
    {
        $this->attributes['packing_list_url'] = Helper::ossPath($packingListUrl);
    }

    public function getInvoiceUrlAttribute($invoiceUrl): ?string
    {
        return Helper::ossUrl($invoiceUrl);
    }

    public function setInvoiceUrlAttribute($invoiceUrl): void
    {
        $this->attributes['invoice_url'] = Helper::ossPath($invoiceUrl);
    }

    public function getOtherUrlAttribute($otherUrl): ?string
    {
        return Helper::ossUrl($otherUrl);
    }

    public function setOtherUrlAttribute($otherUrl): void
    {
        $this->attributes['other_url'] = Helper::ossPath($otherUrl);
    }

    public function getDeliveryInfoAttribute($deliveryInfo): ?string
    {
        // 这里如果是空值或者空字符串 返回原始值
        if (is_null($deliveryInfo) || $deliveryInfo === '') {
            return $deliveryInfo;
        }
        // 进行翻译
        return $this->convertDeliveryInfo($deliveryInfo);
    }

    /**
     * 将物流信息转换为对应的翻译文本
     * 如果找不到对应的映射，则发送飞书通知并返回原始值
     * 枚举值参见 OutboundOrderLogistics::$codeMaps
     */
    protected function convertDeliveryInfo($deliveryInfo): ?string
    {
        // 找不到对应的映射
        $transKey = collect(OutboundOrderLogistics::$codeMaps)->firstWhere('cn', $deliveryInfo)['en'] ?? null;
        // 飞书通知一下去补充新状态的映射
        if (is_null($transKey)) {
            Feishu::sendNotifyText(
                "物流信息翻译失败，订单ID: {$this->id}，物流信息: {$deliveryInfo}，请检查是否有对应的映射。",
                Feishu::LEVEL_ERROR
            );
            return $deliveryInfo; // 找不到映射key也返回原始值
        }
        // 对key进行处理将空格替换为下划线 统一标准
        $transKey = str_replace(' ', '-', $transKey);

        return Helper::trans('delivery-info.' . $transKey);
    }

    /**
     * @return bool
     */
    public function isTruckChannel()
    {
        return $this->shipping_channel_key == static::TYPE_SHIPPING_CHANNEL_TRUCK;
    }

    public function checkShip()
    {
        $ship = $this->shipToAddress();

        if (is_null($ship)) {
            throw new LogicException(Helper::trans("exceptions.address-required"));
        }

        if (is_null($ship->company_name)) {
            throw new LogicException(Helper::trans("exceptions.name-required"));
        }

        if (is_null($ship->state)) {
            throw new LogicException(Helper::trans("exceptions.state-required"));
        }

        if (is_null($ship->city)) {
            throw new LogicException(Helper::trans("exceptions.city-required"));
        }

        if (is_null($ship->street1)) {
            throw new LogicException(Helper::trans("exceptions.address-required"));
        }

        if (is_null($ship->postal_code)) {
            throw new LogicException(Helper::trans("exceptions.zipcode-required"));
        }
    }


    /**
     * 是否允许修改地址
     * 目前仅批量转运使用，其他情况待扩展
     */
    public function canChangeAddress()
    {
        // https://github.com/zipto/backend-app/issues/3242
        if ($this->isTransfer()) {
            if ($this->currentState() == self::STATE_WAITING_FOR_TRACKING) {
                // 判断 订单 是否是 FedEx 或 Ups，若是，且 delivery 下的 box 的 label_image_url 有值，则不允许修改地址
                // 去掉渠道显性判断 UPS_GRD 1. 不允许修改地址
                // 去掉渠道显性判断 FedEx_GRD 1. 不允许修改地址
                // 去掉渠道显性判断 FedEx_GRD_LARGE 1. 不允许修改地址
                /** @var ShippingChannel $shippingChannel */
                $shippingChannel = $this->getShippingChannel();
                if ($shippingChannel && !$shippingChannel->canChangeAddress($this)) { /** @phpstan-ignore-line */
                    return false;
                }
            }
        }
        return !in_array(
            $this->currentState(),
            [
                self::STATE_WAITING_FOR_SHIP,
                self::STATE_UNCHARGED,
                self::STATE_CHARGING,
                self::STATE_FINISHED
            ]
        );
    }


    public function toArray()
    {
        $array = parent::toArray();
        $array['ship_to'] = $this->shipOrderAddress;
        return $array;
    }

    /**
     * User: Yan
     * DateTime: 2024/11/6
     * @param $id
     * @param array $params
     * @return array
     * @throws LogicException
     * 几何设备扫描出库回调回填数据
     */
    public function callbackUpdate($order, array $params): array
    {
        // 不分类型查询出库单
        //检查商品重量是否匹配渠道要求
        $actualWeight = $params['weight'] * 1000;

        // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
        // 因为出口易以客户传的重量扣费
        // 去掉渠道显性判断 ZIPTO_USPS 1. 是否取最大重量为扫描重量
        /** @var OutboundOrder $order */
        /** @var ShippingChannel|null $shippingChannel */
        $shippingChannel = $order->getShippingChannel();
        if ($shippingChannel) {
            $actualWeight = $shippingChannel->calcActualWeight($order, $actualWeight);
        }

        $actualLength = $params['length'];
        $actualWidth = $params['width'];
        $actualHeight = $params['height'];

        if (!is_numeric($actualLength) || !is_numeric($actualWidth) || !is_numeric($actualHeight)) {
            throw new LogicException(Helper::trans('outbound-order.dimension.numeric-required'));
        }

        [$actualLength, $actualWidth, $actualHeight] = Helper::fixAllDimensions((float)$actualLength, (float)$actualWidth, (float)$actualHeight, 'scan-order', $order);
        //实际长宽高都填写的情况下进行校正
        if (!Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
            [$actualLength, $actualWidth, $actualHeight] = Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
        }

        if ($actualWeight > pow(10, 8) || $actualHeight > pow(10, 8) || $actualWidth > pow(10, 8) || $actualLength > pow(10, 8)) {
            throw new LogicException(Helper::trans('outbound-order.dimension.max-value-exceeded'));
        }

        $order->validateOrderItems();

        $shippingChannelTransform = null;
        // 一件代发订单尝试进行渠道转换
        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            $shippingChannelTransform = $order->shippingChannelTransform([
                'weight' => $actualWeight,
                'length' => $actualLength,
                'width' => $actualWidth,
                'height' => $actualHeight,
            ]);
        } else {
            $order->validateShippingChannel(true, [
                'width' => $actualWidth,
                'length' => $actualLength,
                'height' => $actualHeight,
                'weight' => $actualWeight,
            ]);
        }

        DB::transaction(function () use (&$order, $actualWeight, $actualLength, $actualWidth, $actualHeight, $shippingChannelTransform) {

            $order->actual_weight = $actualWeight;
            $order->actual_length = $actualLength;
            $order->actual_width = $actualWidth;
            $order->actual_height = $actualHeight;

            $order->dimension_unit = 'cm';
            // 保存测量完成时间
            if ($order->state_table) {
                $order->state_table = array_merge($order->state_table, [ShippingOrder::SCAN_MEASUREMENT_AT => Carbon::now()->toDateTimeString()]);
            } else {
                $order->state_table = [ShippingOrder::SCAN_MEASUREMENT_AT => Carbon::now()->toDateTimeString()];
            }

            if ($shippingChannelTransform) {
                $order->shipping_channel_key = $shippingChannelTransform['charge_shipping_channel'];
                $meta = ['shipping_channel_transform' => $shippingChannelTransform];
                $order->meta = $order->meta ? array_merge($order->meta, $meta) : $meta;
            }

            $order->save();

            if ($order->state == OutboundOrder::STATE_WAITING_FOR_MEASUREMENT) {// 待测量状态才需要变换状态
                // 标记对应机器人作业已出库
                RobotOrderJobTask::orderOutbound($order->id);

                // 状态从 待测量 -> 未扣费 且 抛入扣费队列
                // 大宗出库单
                try {
                    $order->charge();
                } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
                    if ($order->canRunEvent('deduce_failed')) {
                        $order->runEvent('deduce_failed');
                    }
                    throw new LogicException(Helper::trans('outbound-order.charge.unpaid-status', ['errorMessage' => $e->getMessage()]));
                }
            }
        });

        return [
            'data' => $order
        ];
    }


    /**
     * 是否只有单一商品（即单sku，单数量）
     */
    public function isSingle()
    {
        if ($this->items->isNotEmpty() && $this->items->count() == 1) {
            $item = $this->items->first();
            if ($item->count == 1) {
                return true;
            }
        }
        return false;
    }

    public function isNotSingle()
    {
        return !$this->isSingle();
    }

    /**
     * 订单号是否合规
     * @param string $string
     * @return int|false
     */
    public static function validOrderId(string $string)
    {
        return preg_match('/^[OB]\d{15,16}$/', $string);
    }

    public function setPrintedState()
    {
        if ($this->state == static::STATE_SORTING) {
            $this->last_printed_at = Carbon::now()->format('Y-m-d H:i:s');
            $this->save();
        }
    }

    public function calculateTotalVolume()
    {
        $volume = 0;

        if ($this->isNotTransfer()) { //非批量中转订单
            foreach ($this->items as $item) {
                $volume += $item->commodity->width * $item->commodity->height * $item->commodity->length * $item->count;
            }
        } else {
            foreach ($this->boxes as $box) {
                $volume += $box->calculateTotalVolume();
            }
        }

        return $volume;
    }

    /**
     * @deprecated
     * 查到只在 v1/v2 中有用到： order_price_table
     * 但是 v1/v2 已经废弃了， 本函数应当也可废弃
     */
    public function getOrderPriceTableAttribute()
    {
        Helper::deprecatedLog("getOrderPriceTableAttribute");
        return $this->userViewPriceTable();
    }

    /**
     * 验证 label 一致性
     * @param string $labelImageUrl
     * @param bool $realTime 是否实时验证，默认 true
     */
    public function validateLabelConsistency(string $labelImageUrl, bool $realTime = true)
    {
        // 查询最新的 label_change_logs
        $latestLabelChangeLog = $this->labelChangeLogs()->orderByDesc('id')->first();
        $labelMd5SuffixFromLastLog = $latestLabelChangeLog?->label_md5 ?? 'no md5 suffix from last log matched';

        // 实时验证时，需要构造 labelMd5SuffixFromNow
        if ($realTime) {
            // 区分订单类型
            if (self::TYPE_CUSTOMER_LABEL == $this->order_type || $this->isUserDefinedChannelOrder()) {
                $labelInfo = [
                    'tracking_no' => $this->tracking_no,             // 追踪号
                    'reference_1' => $this->reference_1,             // 参考号1
                    'reference_2' => $this->reference_2,             // 参考号2
                    'ref_no'      => $this->ref_no,                  // 只有 temu 创建的时候有值
                    'items'       => $this->itemsBarcodeCountDesc(), // 条码1 * 数量&条码2 * 数量 拼接字符串
                ];
            } else {
                // 构造 label_md5
                $labelInfo = $this->getLabelInfoForMd5();
            }
        }

        // 类型： getlabel
        if (strpos($labelImageUrl, 'getlabel') !== false) {
            preg_match('/getlabel-[^?.]+/', $labelImageUrl, $matches);
            $labelMd5SuffixFromUrl = $matches[0] ?? 'no md5 suffix from url matched';
            $labelMd5SuffixFromDb = $this->label_md5;

            $waitCheckStrings = [
                'labelMd5SuffixFromUrl' => $labelMd5SuffixFromUrl,
                'labelMd5SuffixFromDb' => $labelMd5SuffixFromDb,
                'labelMd5SuffixFromLastLog' => $labelMd5SuffixFromLastLog,
            ];

            // 实时验证时，需要构造 labelMd5SuffixFromNow
            if ($realTime) {
                $waitCheckStrings['labelMd5SuffixFromNow'] = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->orderId);
            }

            LabelService::validateLabelConsistency($labelImageUrl, $waitCheckStrings, $this->orderId, 'getlabel');
        } elseif (strpos($labelImageUrl, 'watermark') !== false) {
            // 类型： watermark
            preg_match('/watermark-[^?.]+/', $labelImageUrl, $matches);
            $labelMd5SuffixFromUrl = $matches[0] ?? 'no md5 suffix from url matched';
            $labelMd5SuffixFromDb = $this->label_watermark_md5;

            $waitCheckStrings = [
                'labelMd5SuffixFromUrl' => $labelMd5SuffixFromUrl,
                'labelMd5SuffixFromDb' => $labelMd5SuffixFromDb,
                'labelMd5SuffixFromLastLog' => $labelMd5SuffixFromLastLog,
            ];

            // 实时验证时，需要构造 labelMd5SuffixFromNow
            if ($realTime) {
                // 追加水印参数
                // 过滤掉换行符号
                $desc = $this->itemsToDescription();
                $labelInfo['watermarkDesc'] = str_replace("\r\n", "", $desc);
                $waitCheckStrings['labelMd5SuffixFromNow'] = LabelService::getLabelMd5Suffix($labelInfo, 'watermark', $this->orderId);
            }

            LabelService::validateLabelConsistency($labelImageUrl, $waitCheckStrings, $this->orderId, 'watermark');
        } else {
            $msg = "订单:{$this->orderId} 更新 label_image_url 异常，类型非「getlabel 和 watermark」, labelImageUrl:{$labelImageUrl}";
            Helper::WriteLog('validate-outbound-orders-label-consistency', $msg);
            Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);
        }
    }

    /**
     * rename label image url
     * @param string $filename
     * @return string
     */
    public function renameLabelImageUrl(string $filename)
    {
        // 包含 ignore 的文件名，直接返回原始文件名
        if (str_contains($filename, 'ignore')) {
            return $filename;
        }

        if (self::TYPE_CUSTOMER_LABEL == $this->order_type || $this->isUserDefinedChannelOrder()) {
            $labelInfo = [
                'tracking_no' => $this->tracking_no,             // 追踪号
                'reference_1' => $this->reference_1,             // 参考号1
                'reference_2' => $this->reference_2,             // 参考号2
                'ref_no'      => $this->ref_no,                  // 只有 temu 创建的时候有值
                'items'       => $this->itemsBarcodeCountDesc(), // 条码1 * 数量&条码2 * 数量 拼接字符串
            ];
        } else {
            // 构造 label_md5
            $labelInfo = $this->getLabelInfoForMd5();
        }
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $this->orderId);

        $this->label_md5 = $labelMd5Suffix;
        $this->save();

        // 把文件名按照 . 分割为两部分
        $filenameParts = explode('.', $filename);

        // 把文件名的后缀替换为 label_md5 后缀
        $filenameParts[0] .= $labelMd5Suffix;
        $newFileName = implode('.', $filenameParts);

        // 重命名 label_image_url
        Helper::renameOssFile($filename, $newFileName);

        // 保存 label_change_logs
        $this->labelChangeLogs()->create([
            'change_type'     => 'getlabel',
            'label_image_url' => $newFileName,
            'label_md5'       => $this->label_md5,
        ]);

        return $newFileName;
    }

    /** -------- scope 通用查询函数，放在下面 */

    /**
     * 是否缺货
     */
    public function scopeOutOfStock($query, $isOutOfStock)
    {
        if (is_numeric($isOutOfStock) && $isOutOfStock == 1) {
            $query->where('stock_sufficiency', false);
        } elseif (is_numeric($isOutOfStock) && $isOutOfStock == 0) {
            $query->where('stock_sufficiency', true);
        }
        return $query;
    }

    /**
     * 筛选收件人
     */
    public function scopeContactName($query, $contactName, $userId)
    {
        if ($contactName) {
            // 需要先从地址中找出符合条件的订单
            $idsByContactName = OutboundOrder::withTrashed()->where('user_id', $userId)
                ->whereHas('shipTo', function ($query) use ($contactName) {
                    $query->where('contact_name', $contactName);
                })->pluck('id')->toArray();
            $query->whereIn('id', $idsByContactName);
        }
        return $query;
    }

    /**
     * @param $query
     * @param $SKU
     * @param null $fromDate
     * @param null $toDate
     * @param null $userId
     */
    public function scopeBySKU($query, $SKU, $fromDate = null, $toDate = null, $userId = null)
    {
        $querySkus = explode(',', $SKU);
        if (count($querySkus) > 1) { //多个 sku 查询
            $commodities = Commodity::query()->select(['id', 'user_id'])
                ->where(function ($q) use ($querySkus) {
                    $q->whereIn('SKU', $querySkus)
                        ->orWhereIn('barCode', $querySkus);
                })->when($userId, function ($q, $userId) {
                    $q->where('user_id', $userId);
                })->get();
        } else { // 单个sku 查询
            $commodities = Commodity::query()->select(['id', 'user_id'])
                ->when($userId, function ($q, $userId) {
                    $q->where('user_id', $userId);
                })->where(function ($q) use ($querySkus) {
                    $q->where('SKU', 'like', '%' . $querySkus[0] . '%')
                        ->orWhere('barCode', 'like', '%' . $querySkus[0] . '%');
                })->get();
        }
        if ($commodities->isNotEmpty()) {
            $commodityIds = $commodities->pluck('id');
            $query->whereIn('user_id', $commodities->pluck('user_id')->unique())
                ->whereExists(function ($subQuery) use ($commodityIds, $toDate, $fromDate) {
                    $subQuery->selectRaw('1')
                        ->from('order_items')
                        ->where('order_items.orderable_type', OutboundOrder::class)
                        ->whereIn('order_items.commodity_id', $commodityIds)
                        /** @phpstan-ignore-next-line */
                        ->when($fromDate && $toDate, function ($innerQuery) use ($toDate, $fromDate) {
                            return $innerQuery->whereBetween('order_items.created_at', [$fromDate, $toDate]);
                        })
                        ->whereNull('order_items.deleted_at')
                        ->whereColumn('order_items.orderable_id', 'outbound_orders.id');
                });
        } else {
            $query->whereRaw('1 = 0'); // 没有匹配的商品，返回空结果集
        }
        return $query;
    }

    /**
     * 订单号或跟踪号查询
     */
    public function scopeByOrderIdOrTrackingNo($query, $queryMultiOrderId, $userId = null)
    {
        $queryOrderIds = explode(',', $queryMultiOrderId);

        // 需要找订单表
        $idsByOrderId = OutboundOrder::withTrashed()
            ->when($userId, function ($query) use ($userId) {
                return $query->where('user_id', $userId);
            })->where(function ($query) use ($queryOrderIds) {
                $query->whereIn('orderId', $queryOrderIds)
                    ->orWhereIn('tracking_no', $queryOrderIds)
                    ->orWhereIn('erp_order_id', $queryOrderIds);
            })
            ->pluck('id')->toArray();

        // 同时也需要找箱子表（对于批量中转订单
        $idsByBoxTrakingNo = OutboundOrderBox::whereIn('tracking_no', $queryOrderIds)
            ->pluck('order_id')
            ->toArray();

        $query->whereIn('id', array_merge($idsByOrderId, $idsByBoxTrakingNo));
        return $query;
    }

    /**
     * 参考号查询
     */
    public function scopeRefNo($query, $queryRefNo, $userId = null)
    {
        $queryRefNos = explode(",", $queryRefNo);
        $idsByRefNo = OutboundOrder::withTrashed()
            ->when($userId, function ($query) use ($userId) {
                return $query->where('user_id', $userId);
            })
            ->where(function ($query) use ($queryRefNos) {
                $query->whereIn('ref_no', $queryRefNos)
                    ->orWhereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos);
            })
            ->pluck('id')->toArray();
        $query->whereIn('id', $idsByRefNo);
        return $query;
    }

    /**
     * @param $query
     * @return mixed
     * 排除导入中的数据
     */
    public function scopeExcludeImporting($query): mixed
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
    /** -------- Scope 通用查询函数，放在上面 */
}
