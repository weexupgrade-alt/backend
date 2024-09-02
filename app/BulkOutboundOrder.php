<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\Models\BulkOutboundOrderDeliveryItemNewBarcode;
use App\Models\OrderLogistics;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Observers\UserDisableObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\IChargeable;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Notify\Feishu;
use App\Services\Sales\WayfairService;
use App\Services\SnowflakeService;
use App\Services\Lock\SimpleRoughLock;
use App\Traits\CurrencyStorage;
use App\Traits\HasPriceTable;
use App\Traits\HasStateTable;
use App\Traits\ImagesToPdf;
use App\Traits\StateMachine;
use App\Services\UserPanel\UserPanelService;
use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Mockery\Exception;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Str;

/**
 * App\BulkOutboundOrder
 *
 * @property      int $id
 * @property      string|null $shipping_channel_key
 * @property      string $orderId
 * @property      string|null $ref_no
 * @property      string $state
 * @property      string $type
 * @property      int $user_id
 * @property      array|null $meta
 * @property      array|null $price_table
 * @property      \Illuminate\Support\Carbon|null $deleted_at
 * @property      \Illuminate\Support\Carbon|null $created_at
 * @property      \Illuminate\Support\Carbon|null $updated_at
 * @property      bool $is_mws
 * @property      string|null $shipment_id
 * @property      int $auto_label
 * @property      array|null $state_table
 * @property      array|null $addtion_price_table
 * @property      int $warehouse_id
 * @property      string|null $remark
 * @property      string|null $sales_name
 * @property      string|null $sales_order_id
 * @property      string|null $sales_order_meta
 * @property      mixed|null $charged_meta
 * @property      string|null $charged_error
 * @property      string|null $charged_failed_at
 * @property      string|null $erp_name
 * @property      string|null $erp_order_id
 * @property      bool $is_transport
 * @property      array|null $transport_meta
 * @property      string|null $bill_third_party_account
 * @property      string|null $bill_third_party_postal_code
 * @property      string|null $scan_order_at
 * @property      string|null $source 订单来源
 * @property      string|null $type_backup 旧type备份,以后删除
 * @property      string $currency
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDelivery[] $deliveries
 * @property-read int|null $deliveries_count
 * @property-read mixed $actions
 * @property-read mixed $order_price_table
 * @property-read mixed $show_state
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\BulkOutboundOrderDeliveryItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User|null $user
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder newModelQuery()
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder newQuery()
 * @method        static \Illuminate\Database\Query\Builder|BulkOutboundOrder onlyTrashed()
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder query()
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereAddtionPriceTable($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereAutoLabel($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereBillThirdPartyAccount($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereBillThirdPartyPostalCode($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereChargedError($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereChargedFailedAt($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereChargedMeta($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereCreatedAt($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereDeletedAt($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereErpName($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereErpOrderId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereIsMws($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereIsTransport($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereMeta($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereOrderId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder wherePriceTable($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereRefNo($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereRemark($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereSalesName($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereSalesOrderId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereSalesOrderMeta($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereScanOrderAt($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereShipmentId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereShippingChannelKey($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereSource($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereState($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereStateTable($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereTransportMeta($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereType($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereTypeBackup($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereUpdatedAt($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereUserId($value)
 * @method        static \Illuminate\Database\Eloquent\Builder|BulkOutboundOrder whereWarehouseId($value)
 * @method        static \Illuminate\Database\Query\Builder|BulkOutboundOrder withTrashed()
 * @method        static \Illuminate\Database\Query\Builder|BulkOutboundOrder withoutTrashed()
 * @mixin         \Eloquent
 */
class BulkOutboundOrder extends LockableOrder implements Auditable, IChargeable
{
    use HasSnowflakePrimary;
    use ImagesToPdf;

    use \OwenIt\Auditing\Auditable;
    use StateMachine;
    use HasPriceTable;
    use HasStateTable;
    use SoftDeletes;
    use AssignWarehouse;
    use CurrencyStorage;

    private static $deliveryOrderMap = [];
    private $chargeManager = null;

    private $backendTaskMark = null;
    private $backendTaskMarkLoaded = null;
    public $cached_trackings = null;
    private $cached_commodities = null;

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id'                => '大宗出库单',
        'trackingNo'        => 'trackingNo',
        'length'            => '长',
        'width'             => '宽',
        'height'            => '高',
        'unit'              => '尺寸单位',
        'dimensionImageSrc' => '尺寸照片',
        'parcelImageSrc'    => '包裹照片',
    ];
    // 大宗订单批量确认时，临时记录BackendTask的模型ID
    public $backendTaskId = null;

    protected $casts = [
        'meta' => 'array',
        'price_table' => 'array',
        'addtion_price_table' => 'array',
        'state_table' => 'array',
        'transport_meta' => 'array',
    ];

    protected $appends = [
        'actions',
        'show_state',
        'custom_channel' //是否自提
    ];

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

    public const STATE_DRAFT = 'draft';
    public const STATE_WAITING_FOR_SUB_BOX = 'waiting_for_sub_box';
    public const STATE_WAITING_FOR_CONFIRM_SUB_BOX = 'waiting_for_confirm_sub_box';
    public const STATE_WAITING_FOR_PACKING_SLIP = 'waiting_for_packing_slip';
    public const STATE_WAITING_FOR_TRACKING = 'waiting_for_tracking';
    public const STATE_WAITING_FOR_SHIP = 'waiting_for_ship';
    public const STATE_UNCHARGED = 'uncharged';
    public const STATE_CHARGING = 'charging';
    public const STATE_FINISHED = 'finished';

    public const CACHE_FIELD_TRACKINGS = 'cached_trackings';
    public const CACHE_FIELD_COMMODITIES = 'cached_commodities';

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'search-equals-user_id',
                'validations' => [
                    'isNumeric' => true
                ],
            ],
            [
                'type' => 'tag',
                'label' => '订单号/运单号',
                'name' => 'multiOrderIdOrTrackingNo',
            ],
            [
                'type' => 'tag',
                'label' => 'SKU',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ],
            ],
            [
                'type' => 'tag',
                'label' => 'ref_no',
                'name' => 'search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2',
            ],
            [
                'type' => 'select',
                'label' => 'type',
                'name' => 'search-equals-type',
                'options' => 'enums.bulk.outbound-order.newtype',
            ],
            self::filterDate(),
            [
                'type' => 'select',
                'label' => 'state',
                'name' => 'search-equals-state',
                'options' => 'enums.bulk.outbound-order.state',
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
            static::STATE_FINISHED,
        ];
    }

    public static function typesForScan()
    {
        return [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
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
            static::STATE_UNCHARGED,
            static::STATE_CHARGING,
            static::STATE_FINISHED
        ];

        $events = [
            [
                'name' => 'to_lock_and_sort', //锁定进入等待分拣
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING],
                'to' => static::STATE_ACCOUNTING_INVENTORY,
                'before' => function () {
                    $this->validateLable();

                    $this->validateShippingChannel();

                    if (!$this->autoGetLable()) {
                        throw new LogicException('get label failed.');
                    }
                    SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_BULK_ORDER_CHANGE_STATE);
                    $this->confirm_at = Carbon::now();
                },
                'after' => function () {
                    $this->fireConfirmedEvent();
                }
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
                'from' => [static::STATE_CONFIRMING, static::STATE_WAITING_FOR_SORT],
                'to' => static::STATE_DRAFT,
                'before' => function () {
                    $this->cancelConfirm();
                    $this->cancelBackLog();
                },
                'after' => function () {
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
                    $this->setPrintedState();
                },
                'after' => function () {
                    $this->decideAndDoConfirm();
                },
            ],
            [
                'name' => 'waiting_for_sub_box',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'before' => function () {
                    $this->subBoxes();
                },
                'after' => function () {
                    $this->saveStateTable();
                    $this->performWarehouseHandleItems();
                    $this->checkSubBox();
                }
            ],
            [
                'name' => 'no_sub_box_confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'before' => function () {
                },
                'after' => function () {
                    $this->saveStateTable();
                    $this->performWarehouseHandleItems();
                }
            ],
            [
                'name' => 'waiting_for_packing_slip_confirm',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'before' => function () {
                },
                'after' => function () {
                    $this->saveStateTable();
                    $this->performWarehouseHandleItems();
                }
            ],
            [
                'name' => 'waiting_for_ship_confirm',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_WAITING_FOR_SHIP,
                'before' => function () {
                },
                'after' => function () {
                    $this->saveStateTable();
                    $this->performWarehouseHandleItems();
                }
            ],
            [
                'name' => 'sub_box',
                'from' => static::STATE_WAITING_FOR_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'before' => function () {
                    // 检查订单是否缺货
                    if (true !== $this->isStockSufficiency()) {
                        // 订单锁库失败
                        throw new LogicException('库存不足，订单锁定库存失败');
                    }

                    // 检查订单 item 是否库充足
                    $this->isAllItemsHasBackLog();
                },
                'after' => function () {
                    $this->saveStateTable();
                    MessageHelper::createBulkOutboundOrderSubBoxMessage($this->user_id, $this->getOrderId(), $this->warehouse_id);
                }
            ],
            [
                'name' => 'revert_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'after' => function () {
                    $this->saveStateTable();
                }
            ],
            [
                'name' => 'confirm_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'before' => function () {
                    // 检查订单是否缺货
                    if (true !== $this->isStockSufficiency()) {
                        // 订单锁库失败
                        throw new LogicException('库存不足，订单锁定库存失败');
                    }

                    // 检查订单 item 是否库充足
                    $this->isAllItemsHasBackLog();
                },
                'after' => function () {
                    $this->saveStateTable();
                }
            ],
            [
                'name' => 'confirm_packing_slip',
                'from' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'to' => static::STATE_WAITING_FOR_TRACKING,
                'before' => function () {
                    $this->checkForcePackingSlip();
                    // 自提订单不计算运费
                    $delivery = $this->deliveries()->first();
                    if ($delivery && $delivery->custom_channel) {
                        return;
                    }
                    $this->calcBaseShippingCharge();
                },
                'after' => function () {
                    $this->saveStateTable();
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
                    $this->saveStateTable();
                    $balance = $this->user->getUserForPanelForCurrency($this->currency)['balance'];
                    MessageHelper::createBulkOutboundOrderReadyShippedMessage($this->user_id, $this->getOrderId(), $this->price_table['sum'], $balance, $this->warehouse_id);
                }
            ],
            [
                'name' => 'check_finish',
                'from' => static::STATE_WAITING_FOR_SHIP,
                'to' => static::STATE_UNCHARGED,
                'before' => function () {
                    $this->saveStateTable();
                },
                'after' => function () {
                    $this->saveStateTable();
                }
            ],
            [
                'name' => 'check_revert',
                'from' => static::STATE_UNCHARGED,
                'to' => static::STATE_WAITING_FOR_SHIP,
                'after' => function () {
                    $this->scan_order_at = null;
                    $this->save();
                },
            ],
            [
                'name' => 'deduce_failed',
                'from' => static::STATE_WAITING_FOR_SHIP,
                'to' => static::STATE_UNCHARGED,
                'after' => function () {
                    $this->saveStateTable();
                }
            ],
            [
                'name' => 'deduce_success',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_UNCHARGED, static::STATE_CHARGING],
                'to' => static::STATE_FINISHED,
                'before' => function () {
                    $this->saveStateTable();
                    $this->savePriceTable();
                    $this->deduceInventory();
                },
                'after' => function () {
                    $this->saveStateTable();
                    // 标记关联的机器人任务已出库
                    $this->markRobotOrderJobTasks();
                }
            ],
            [
                'name' => 'run_charge',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_UNCHARGED],
                'to' => static::STATE_CHARGING,
            ],
            [
                'name' => 'revert_charge',
                'from' => [static::STATE_CHARGING],
                'to' => static::STATE_UNCHARGED,
            ],
        ];

        $this->createMachine($states, static::STATE_DRAFT, $events);
    }

    public function setPrintedState()
    {
        if (
            in_array(
                $this->type,
                [
                    static::TYPE_BILL_TO_THIRD,
                    static::TYPE_CUSTOMER_LABEL
                ]
            ) && $this->state == static::STATE_SORTING
        ) {
            $this->last_printed_at = Carbon::now();
            $this->save();
        }
    }

    public function logistics()
    {
        $this->morphMany(OrderLogistics::class, 'order');
    }

    public function temuBulkBatchOrder()
    {
        return $this->hasOne(TemuQueryBulkBatchOrderList::class, 'bulk_outbound_order_id');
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


    public static function getOrderIdPrefix()
    {
        return 'B';
    }

    public static function deliveryOrderMap($deliveryId)
    {
        if (!isset(static::$deliveryOrderMap[$deliveryId])) {
            $de = BulkOutboundOrderDelivery::find($deliveryId);
            if ($de) {
                static::$deliveryOrderMap[$deliveryId] = $de->order_id;
            }
        }
        return isset(static::$deliveryOrderMap[$deliveryId]) ? static::$deliveryOrderMap[$deliveryId] : null;
    }

    public static function markBoxesTrackingUpdate($deliveryId)
    {
        if ($orderId = static::deliveryOrderMap($deliveryId)) {
            DataCaches::markForUpdate(static::class, $orderId, static::CACHE_FIELD_TRACKINGS);
        }
    }

    public static function markCommoditiesUpdate($deliveryId)
    {
        if ($orderId = static::deliveryOrderMap($deliveryId)) {
            DataCaches::markForUpdate(static::class, $orderId, static::CACHE_FIELD_COMMODITIES);
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     * 所属仓库
     */
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }


    public function deliveries()
    {
        return $this->hasMany(BulkOutboundOrderDelivery::class, 'order_id')->orderBy('id');
    }

    public function boxes()
    {
        return $this->hasManyThrough(BulkOutboundOrderDeliveryBox::class, BulkOutboundOrderDelivery::class, 'order_id', 'delivery_id')->orderBy('id', 'asc');
    }

    /**
     * items
     * @return HasManyThrough
     */
    public function items()
    {
        return $this->hasManyThrough(BulkOutboundOrderDeliveryItem::class, BulkOutboundOrderDelivery::class, 'order_id', 'delivery_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function canDelete()
    {
        return !in_array($this->state, static::canNotDeleteStates()) || $this->canDeleteNoPrint();
    }

    /**
     * 删除未打印的大宗订单
     * 状态为 草稿｜等待发货
     * 目前仅 三方面单 直连/上传
     *
     * @return bool
     */
    public function canDeleteNoPrint()
    {
        return in_array(
            $this->type,
            [
                static::TYPE_BILL_TO_THIRD,
                static::TYPE_CUSTOMER_LABEL
            ]
        ) && empty($this->last_printed_at) && in_array(
            $this->state,
            [
                static::STATE_DRAFT,
                static::STATE_WAITING_FOR_SHIP,
            ]
        );
    }

    public function canAdminDelete()
    {
        return !in_array($this->state, static::adminCanNotDeleteStates());
    }


    public function canExportSubox()
    {
        return !in_array(
            $this->state,
            [
                static::STATE_DRAFT,
                static::STATE_WAITING_FOR_SUB_BOX,
                static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            ]
        );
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

    public function canCacheShippingCharge()
    {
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
        return in_array(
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
            $this->type,
            [
                static::TYPE_CUSTOMER_LABEL,
                static::TYPE_BILL_TO_THIRD,
            ]
        );
    }

    public function canGetLabel()
    {
        return $this->type != static::TYPE_CUSTOMER_LABEL;
    }

    public function canTransport()
    {
        return $this->is_transport;
    }

    // 判断是否需要自动分箱 （总数量/总sku数<3 不需要分箱）
    public function noAutoSubBox()
    {

        $skus = explode(";", $this->skus());
        $itemsTotal = $this->countItems();

        return round($itemsTotal / count($skus), 1) < 3;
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
        return in_array($this->type, [
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
        ]);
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

    public static function supportOrderTypes()
    {
        return [
            static::TYPE_TRANSFER,
            static::TYPE_CUSTOMER_LABEL,
            static::TYPE_BILL_TO_THIRD,
            static::TYPE_VC,
        ];
    }

    public static function types()
    {
        return [
            ['type' => static::TYPE_TRANSFER, 'name' => '中转'],
            ['type' => static::TYPE_CUSTOMER_LABEL, 'name' => '客户自传'],
            ['type' => static::TYPE_BILL_TO_THIRD, 'name' => '第三方打单'],
            ['type' => static::TYPE_VC, 'name' => 'VC'],
        ];
    }

    public function getOrderPriceTableAttribute()
    {
        return $this->userViewPriceTable();
    }

    public function getActionsAttribute()
    {
        // view 查看
        // cancal_confirm 退回草稿
        // edit 修改
        // delete 删除
        // confirm 确认订单
        // edit-tracking 发货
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
        $showState = $this->state;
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
        return $showState;
    }

    public function getCustomChannelAttribute()
    {
        if ($this->type == self::TYPE_VC) {
            return false;
        }

        // 如果关联的 bulk_outbound_order_deliveries 能找到 custom_channel = 1 的记录，则为 true
        $customChannel = false;
        $deliveries = $this->deliveries;
        if ($deliveries) {
            foreach ($deliveries as $delivery) {
                if ($delivery->custom_channel) {
                    $customChannel = true;
                    break;
                }
            }
        }
        return $customChannel;
    }

    protected function getBackendTaskMark($reload = false)
    {
        if (!isset($this->backendTaskMarkLoaded) || $reload) {
            $this->backendTaskMark = BackendTaskService::getJobMark(BulkOutboundOrder::class, $this->id);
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
        $backendTaskMark = $this->getBackendTaskMark();
        if ($backendTaskMark['action'] === 'delete') {
            return [];  //大宗订单目前controller是无法看到或处理被删除的订单。
        }
        if ($this->deleted_at) {
            return ['view'];
        }
        $actions = ['view', 'edit-mark'];

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'to_lock_and_sort') {
                $actions = array_merge($actions, ['edit', 'confirm']);
            }
        }

        if ($this->state == static::STATE_WAITING_FOR_SORT) {
            $actions = array_merge($actions, ['cancel_confirm']);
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

        if ($this->canDelete()) {
            $actions[] = 'delete';
        }

        return $actions;
    }

    protected function getAdminActions()
    {
        $backendTaskMark = $this->getBackendTaskMark();
        if ($backendTaskMark['action'] === 'delete') {
            return [];  //大宗订单目前controller是无法看到或处理被删除的订单。
        }
        if ($this->deleted_at) {
            return ['view'];
        }
        $actions = ['view'];
        if ($this->isState(static::STATE_WAITING_FOR_SUB_BOX)) {
            $actions[] = 'sub-box';
        }

        if ($this->isState(static::STATE_WAITING_FOR_TRACKING) || $this->isState(static::STATE_WAITING_FOR_SHIP)) {
            $actions[] = 'edit-tracking';
        }

        if ($this->isState(static::STATE_UNCHARGED)) {
            $actions[] = 'charging';
        }

        if ($this->canAdminDelete() && $backendTaskMark['action'] !== 'delete') {
            $actions[] = 'delete';
        }

        return $actions;
    }


    public function confirm()
    {
        if ($this->isThird()) { //第三方订单走分拣流程
            // 之前是调用 mark_label 打水印，然后进入等待分拣状态
            // 现在打水印放在锁定库存之后，所以这里流程变更，触发 to_lock_and_sort 事件
            $this->runEvent('to_lock_and_sort');
        } else {
            $this->decideAndDoConfirm(); //其他订单不变
        }
    }

    /**
     * @throws
     */
    public function decideAndDoConfirm()
    {
        if ($this->isThird()) {
            $this->runEvent('waiting_for_ship_confirm');
        } elseif ($this->canTransport()) {
            $this->runEvent('waiting_for_packing_slip_confirm');
        } else {
            // 触发锁库
            $this->tryLockStockSufficiency();

            // 生成下架方案
            $this->tryLockItems();

            if ($this->noAutoSubBox()) {
                $this->runEvent('no_sub_box_confirm');
            } else {
                $this->runEvent('waiting_for_sub_box');
            }
        }
    }

    public function calUsed($packages, $volume)
    {
        foreach ($packages as $package) {
            $volume = $package['volume'] - $volume;
            //计算利用率
            $used = (1 - number_format($volume / $package['volume'], 2)) * 100;
            return $used;
        }

        return 0;
    }

    public function getShippingChannelKey()
    {
        $keys = [];

        foreach ($this->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            $keys[] = $delivery->getShippingChannelKey();
        }

        $keys = collect($keys)->unique();
        $count = $keys->count();

        if ($count > 1) {
            throw new LogicException("found {$count} != 1 deliveries in this order.");
        }

        return $keys->first();
    }

    public function getShippingChannel()
    {
        foreach ($this->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                continue;
            }
            return $channel;
        }
    }

    public function validateShippingChannel()
    {
        foreach ($this->deliveries as $delivery) {
            if ($delivery->isFedExChannel() || $delivery->isUPSChannel()) {
                if ($this->type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    if (!$this->bill_third_party_account || !$this->bill_third_party_postal_code) {
                        throw new LogicException('bill third party account required.');
                    }
                    return true;
                }
            }
        }
    }

    public function validateOrderItems()
    {
        foreach ($this->deliveries as $delivery) {
            // 存在缺货的delivery 校验失败
            if ($delivery->stockOut()) {
                throw new LogicException(__("exceptions.not-enough-inventory"));
            }
        }

        return true;
    }

    public function calcBaseShippingCharge()
    {
        $order = $this;
        $this->deliveries->each(
            function ($delivery) use ($order) {
                $delivery->current_order = $order;

                $delivery->boxes->each(
                    function ($box) use ($order, $delivery) {
                        $box->current_order = $order;
                        $box->current_delivery = $delivery;
                    }
                );
            }
        );

        foreach ($this->deliveries as $delivery) {
            $channel = $delivery->getShippingChannel();
            if (!$channel) {
                return null;
            }

            try {
                $updateBoxes = [];
                foreach ($delivery->boxes as $box) {
                    $order = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);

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
                    BulkOutboundOrderDeliveryBox::whereIn('id', array_column($updateBox, 'id'))->update(
                        [
                            'base_shipping_charge' => array_first($updateBox)->base_shipping_charge,
                        ]
                    );
                }
            } catch (\Exception $e) {
                throw new LogicException($e->getMessage());
            }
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

    public function createBillToThirdOrderFromData($deliveries)
    {
        if (count($deliveries) > 1) {
            throw new LogicException('One delivery required.');
        }

        $delivery = $deliveries[0];

        $boxes = $delivery['boxes'];
        if (count($boxes) > 1) {
            throw new LogicException('该订单类型只能创建一个箱子。');
        }
        $formData = $delivery['formData'];

        $addressData = isset($formData['ship_to']) ? $formData['ship_to'] : null;
        unset($formData['ship_to']);

        // 发货信息
        $delivery = new BulkOutboundOrderDelivery($formData);
        $this->deliveries()->save($delivery);

        // 地址信息
        if ($addressData) {
            if ($delivery->shipTo) {
                $delivery->shipTo->update($addressData);
            } else {
                $deliveryAddress = new OrderAddress($addressData);
                $delivery->shipTo()->save($deliveryAddress);
            }
        }

        foreach ($boxes as $index => $boxData) {
            $items = $boxData['items'];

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
                            'key' => 'Box' . ($index + 1)
                        ]
                    )
                );
            }

            // 发货信息中包含的货物
            foreach ($items as $item) {
                $commodity = BulkCommodity::query()
                    ->withoutDisabled()
                    ->where('id', $item['id'])
                    ->where('user_id', \auth()->id())
                    ->first();

                if (!$commodity) {
                    throw new LogicException('Box' . ($index + 1) . "产品" . $item['id'] . "不存在, 请检查");
                }

                $deliveryItem = new BulkOutboundOrderDeliveryItem(
                    [
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]
                );
                $delivery->items()->save($deliveryItem);
            }

            // 发货信息分箱
            $newBox = new BulkOutboundOrderDeliveryBox();
            $newBox->type = 'box';

            // 包材选项：
            if (isset($boxData['package_type']) && !BulkOutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                throw new LogicException("不支持的包材选项" . $boxData['package_type']);
            } elseif (isset($boxData['package_type']) && BulkOutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                $newBox->package_type = $boxData['package_type'];
            }

            $delivery->boxes()->save($newBox);

            // 发货信息分箱包含的货物
            foreach ($items as $item) {
                $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $item['id'];
                $boxItem->count = $item['count'];
                $newBox->items()->save($boxItem);
            }
        }
    }

    public function createCustomerLabelOrderFromData($boxes, $packingSlipB64 = null, $deliveryData = [])
    {
        if (count($boxes) > 1) {
            throw new LogicException('该订单类型只能创建一个箱子。');
        }
        // 发货信息
        $delivery = new BulkOutboundOrderDelivery();
        if (!empty($deliveryData)) {
            foreach ($deliveryData as $key => $value) {
                $delivery->$key = $value;
            }
        }
        $this->deliveries()->save($delivery);

        $year = date('Y');
        $month = date('m');

        if ($packingSlipB64) {
            $key = "packing-slips/{$year}/{$month}/" . Helper::createUuid();
            $delivery->packing_slip_url = Helper::uploadBase64Image($packingSlipB64, $key);
            $delivery->save();
        }

        foreach ($boxes as $index => $boxData) {
            $mergeItems = [];
            $itemsCount = 0;
            foreach ($boxData['items'] as $boxItem) {
                if (!is_numeric($boxItem['count']) || $boxItem['count'] <= 0) {
                    // 每个货物的数量都必须大于0
                    $itemsCount = null;
                    break;
                }
                // 合并相同ID的 Item
                if (isset($mergeItems[$boxItem['id']])) {
                    $mergeItems[$boxItem['id']]['count'] += $boxItem['count'];
                } else {
                    $mergeItems[$boxItem['id']] = $boxItem;
                }
                $itemsCount += $boxItem['count'];
            }
            $items = array_values($mergeItems);

            if (count($items) == 0 || !$itemsCount) {
                throw new LogicException(
                    __(
                        "exceptions.item-required-for",
                        [
                            'key' => 'Box' . ($index + 1)
                        ]
                    )
                );
            }

            //            if (!Helper::isAPIV2PassValidateTrackingAndLabelUser()) { // 指定客户不验重
            if (!isset($boxData['tracking_no'])) {
                throw new LogicException(
                    __(
                        "exceptions.tracking-required-for",
                        [
                            'key' => 'Box' . ($index + 1)
                        ]
                    )
                );
            }

            // 创建时跟踪号重复则弹框提醒
            $info = BulkOutboundOrderDeliveryBox::query()
                ->where('tracking_no', $boxData['tracking_no'])
                ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                ->whereHas('delivery.order')
                ->first();

            if ($info) {
                throw new LogicException(__("exceptions.tracking-repeat", [
                    'key' => 'Box' . ($index + 1)
                ]));
            }

            if (!isset($boxData['label_image_url']) && !isset($boxData['label_image_base64'])) {
                throw new LogicException(
                    __(
                        "exceptions.label-required",
                        [
                            'key' => 'Box' . ($index + 1)
                        ]
                    )
                );
            }
            //            }

            // 发货信息中包含的货物
            foreach ($items as $item) {
                $commodity = BulkCommodity::query()
                    ->withoutDisabled()
                    ->where('id', $item['id'])
                    ->where('user_id', \auth()->id())
                    ->first();

                if (!$commodity) {
                    throw new LogicException('Box' . ($index + 1) . "产品" . $item['id'] . "不存在, 请检查");
                }

                $deliveryItem = new BulkOutboundOrderDeliveryItem(
                    [
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]
                );
                $delivery->items()->save($deliveryItem);
            }

            // 发货信息分箱
            $newBox = new BulkOutboundOrderDeliveryBox();
            $newBox->type = 'box';
            if (isset($boxData['tracking_no'])) {
                // 检验下 tracking_no 的格式
                Validator::make(
                    ['tracking_number' => $boxData['tracking_no']],
                    GeneralParameterValidationParams::$validateTrackingNumber['rule'],
                    GeneralParameterValidationParams::$validateTrackingNumber['message']
                )->validate();
                $newBox->tracking_no = Helper::removeBlank($boxData['tracking_no']);
            }

            // 包材选项：
            if (isset($boxData['package_type']) && !BulkOutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                throw new LogicException("不支持的包材选项" . $boxData['package_type']);
            } elseif (isset($boxData['package_type']) && BulkOutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                $newBox->package_type = $boxData['package_type'];
            }


            if (!isset($boxData['label_image_url'])) {
                $boxData['label_image_url'] = null;
            }

            // 如果传递的 label_image_url 存在， 那么则直接使用
            if (isset($boxData['label_image_url'])) {
                $labelImageUrl = $boxData['label_image_url'];

                // 如果包含 label-of-pdfs 信息，则跳过不处理
                if (!str_contains($labelImageUrl, 'label-of-pdfs/')) {
                    // 请求文件内容
                    $base64Data = Helper::curl($labelImageUrl, false, false, true);
                    if ($base64Data === false) {
                        \App\Services\Notify\Feishu::sendNotifyText('label_image_url 下载失败，原地址' . $labelImageUrl, Feishu::LEVEL_INFO, [
                            Feishu::TAG_TIMEOUT
                        ]);
                        throw new LogicException('label_image_url 下载失败，原地址' . $labelImageUrl);
                    }
                    $base64Data = base64_encode($base64Data);
                    Helper::writeLog('v2-label-pdf-submit', $labelImageUrl);
                    Helper::writeLog('v2-label-pdf-submit', $base64Data);
                    // 查看文件类型，
                    $extension = Helper::getBase64Extension($base64Data);
                    if (!in_array($extension, ['png', 'jpg', 'pdf'])) {
                        throw new LogicException('label_image_url 不支持的文件类型：' . $extension);
                    }

                    try {
                        if (in_array($extension, ['png', 'jpg'])) {
                            // 如果传递的是图片，那么则转化为pdf
                            $pdfPath = $this->base64ToPdf($base64Data);
                            $aliPath = 'label-of-pdfs/' . date('Y/m') . '/label-of-pdfs-' . rand(1000, 9999) . '-' . $this->orderId . '.pdf';
                            $boxData['label_image_url'] = Helper::uploadOss($pdfPath, $aliPath, 'application/pdf');
                            Helper::writeLog('debug', $boxData['label_image_url']);
                        } else {
                            // 如果是pdf 那么则直接存储
                            $pdfPath = $base64Data;
                            $aliPath = 'label-of-pdfs/' . date('Y/m') . '/label-of-pdfs-' . rand(1000, 9999) . '-' . $this->orderId . '.pdf';
                            $boxData['label_image_url'] = Helper::uploadOss($pdfPath, $aliPath, 'application/pdf', true);
                            Helper::writeLog('debug', $boxData['label_image_url']);
                        }
                    } catch (LogicException $e) {
                        \App\Services\Notify\Feishu::sendNotifyText("failed " . str_limit($e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                            Feishu::TAG_EXCEPTION
                        ]);
                        throw new LogicException($e->getMessage());
                    } catch (\Exception $e) {
                        Log::info("图片转PDF失败:", [$e->getMessage()]);
                        \App\Services\Notify\Feishu::sendNotifyText(str_limit("orderId:{$this->orderId}--" . $e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                            Feishu::TAG_EXCEPTION
                        ]);
                        throw new LogicException('PDF 处理异常，请重新检查提交');
                    }
                }
            }

            if (isset($boxData['label_image_base64'])) {
                $key = "label-of-images/{$year}/{$month}/" . Helper::createUuid();
                $boxData['label_image_url'] = Helper::uploadBase64Image($boxData['label_image_base64'], $key);
                try {
                    // 指定ERP上传图片转PDF
                    if (Helper::isAPIV2ConvertImageToPDFERP($this->erp_name)) {
                        $extension = Helper::getBase64Extension($boxData['label_image_base64']);
                        if (!in_array($extension, ['png', 'jpg'])) {
                            throw new LogicException("不支持的label格式:" . $extension);
                        }
                        $pdfPath = $this->base64ToPdf($boxData['label_image_base64']);
                        $aliPath = 'label-of-pdfs/' . date('Y/m') . '/label-of-pdfs-' . rand(1000, 9999) . '-' . $this->orderId . '.pdf';
                        $boxData['label_image_url'] = Helper::uploadOss($pdfPath, $aliPath, 'application/pdf');
                        Helper::writeLog('debug', $boxData['label_image_url']);
                    }
                } catch (LogicException $e) {
                    \App\Services\Notify\Feishu::sendNotifyText("failed " . str_limit($e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                        Feishu::TAG_EXCEPTION
                    ]);
                    throw new LogicException($e->getMessage());
                } catch (\Exception $e) {
                    Log::info("图片转PDF失败:$key", [$e->getMessage()]);
                    \App\Services\Notify\Feishu::sendNotifyText(str_limit("orderId:{$this->orderId}--" . $e->getMessage(), 3000), Feishu::LEVEL_ERROR, [
                        Feishu::TAG_EXCEPTION
                    ]);
                }
            }


            $newBox->label_image_url = $boxData['label_image_url'];

            $delivery->boxes()->save($newBox);

            // 发货信息分箱包含的货物
            foreach ($items as $item) {
                $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $item['id'];
                $boxItem->count = $item['count'];
                $newBox->items()->save($boxItem);
            }
        }
    }

    public function createOrderFromData($data, $isTransport = false)
    {
        if (in_array($this->type, static::typesForScan())) {
            if (count($data) > 1 || count($data['boxes']) > 1) {
                throw new LogicException('该订单类型只能创建一个箱子。');
            }
        }
        foreach ($data as $index => $deliveryData) {
            if (!isset($deliveryData['formData'])) {
                throw new LogicException(
                    __(
                        "exceptions.delivery-shipto-error",
                        [
                            'index' => ($index + 1)
                        ]
                    )
                );
            }

            $formData = $deliveryData['formData'];

            $addressData = isset($formData['consigneeAddress']) ? $formData['consigneeAddress'] : null;
            unset($formData['consigneeAddress']);

            if (!$isTransport) {
                $items = $deliveryData['commodities'];
            } elseif ($isTransport && isset($deliveryData['boxes'])) {
                // $deliveries["boxes"]:
                // [
                //     {
                //         "entryId": "头程号ASN",
                //         "boxIndex": "箱号",
                //         "box_id": 123,
                //         "items": [
                //             {
                //                 "commodity_id": 1,
                //                 "barCode": "条码",
                //                 "SKU": "SKU",
                //                 "count": 1
                //             }
                //         ]
                //     }
                // ]
                $boxes = $deliveryData['boxes'];
                $items = [];
                foreach ($boxes as $box) {
                    $box = BulkWarehouseEntryBox::find($box['box_id']);
                    if (!$box->validateTransport($box['items'], true)) {
                        throw new LogicException("Invalid bulk outbound order box params.");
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
                throw new LogicException("Invalid bulk outbound order transport params.");
            }

            // 发货信息
            $delivery = new BulkOutboundOrderDelivery($formData);
            $this->deliveries()->save($delivery);

            // 地址信息
            if ($addressData) {
                if ($delivery->shipTo) {
                    $delivery->shipTo->update($addressData);
                } else {
                    $deliveryAddress = new OrderAddress($addressData);
                    $delivery->shipTo()->save($deliveryAddress);
                }
            }

            if (count($items) == 0) {
                throw new LogicException(
                    __(
                        "exceptions.delivery-items-error",
                        [
                            'index' => ($index + 1)
                        ]
                    )
                );
            }

            // 发货信息中包含的货物
            foreach ($items as $item) {
                $validateMessages = [
                    'count.integer' => '商品总数量必须是大于等于1的整数',
                    'count.gte' => '商品总数量必须是大于等于1的整数',
                ];
                Validator::make(
                    $item,
                    ['count' => 'integer|gte:1'],
                    $validateMessages
                )->validate();

                $deliveryItem = new BulkOutboundOrderDeliveryItem(
                    [
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]
                );
                $delivery->items()->save($deliveryItem);

                if (isset($item['newBarcodes'])) {
                    // 移除掉空的条码 和 数量
                    $item['newBarcodes'] = array_filter($item['newBarcodes'], function ($newBarcode) {
                        return !empty($newBarcode['new_barcode']) && !empty($newBarcode['count']);
                    });
                    $sumNewBarcodes = array_sum(array_column($item['newBarcodes'], 'count'));
                    if (count($item['newBarcodes']) > 0 && $sumNewBarcodes != $item['count']) {
                        throw new LogicException("新条码数量与商品数量不一致，新条码数量:{$sumNewBarcodes}，商品数量:{$item['count']}");
                    }
                    foreach ($item['newBarcodes'] as $newBarcode) {
                        // 验证新条码，与系统中输入条码规则一致
                        $this->validate($newBarcode, ['new_barcode' => 'letters|min:5|max:35', 'count' => 'gte:1']);

                        $deliveryItem->newBarcodes()->save(new BulkOutboundOrderDeliveryItemNewBarcode([
                            'new_barcode' => $newBarcode['new_barcode'],
                            'count' => $newBarcode['count'],
                        ]));
                    }
                }
            }

            if ($isTransport) {
                foreach ($boxes as $box) {
                    // 发货信息分箱
                    $newBox = new BulkOutboundOrderDeliveryBox();
                    $newBox->type = 'box';
                    $delivery->boxes()->save($newBox);

                    // 发货信息分箱包含的货物
                    // boxes: [{"items": [{"commodity_id": 1, "count": 1}]}]
                    foreach ($box["items"] as $item) {
                        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $item['commodity_id'];
                        $boxItem->count = $item['count'];
                        $newBox->items()->save($boxItem);
                    }
                }
            }
        }
    }

    public function userViewPriceTable()
    {
        $priceTable = $this->price_table;

        if (!isset($priceTable['items'])) {
            return $priceTable;
        }

        $baseChargeIndex = null;
        $serviceChargeIndex = null;

        foreach ($priceTable['items'] as $index => $item) {
            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
            if ($item['name'] == '服务费') {
                $serviceChargeIndex = $index;
            }

            if ($item['name'] == '基础运费' || $item['name'] == '运费') {
                $baseChargeIndex = $index;
            }
        }

        if ($serviceChargeIndex) {
            $priceTable['items'][$baseChargeIndex]['price'] += $priceTable['items'][$serviceChargeIndex]['price'];
            $priceTable['items'][$baseChargeIndex]['base'] += $priceTable['items'][$serviceChargeIndex]['price'];
            unset($priceTable['items'][$serviceChargeIndex]);
        }

        $res = $priceTable;
        $res['items'] = collect($priceTable['items'])->values();
        return $res;
    }

    public function autoSetTray()
    {
        $trayCount = 0;
        //如果渠道是卡车自动计算托盘数量  大箱每20箱装一个托盘 中箱30个装一个托盘
        $bigBox = 0;
        $middleBox = 0;

        // foreach ($this->deliveries as $delivery) {
        //     if ($delivery->isTruckChannel()) {
        //         $boxes = $delivery->boxes;
        //         foreach ($boxes as $box) {
        //             if ($box->packing_material_id > 0) {
        //                 if ($box->packing_material_id == current($packages)) {
        //                     $bigBox++;
        //                 } else {
        //                     $middleBox++;
        //                 }
        //             }
        //         }
        //     }
        // }

        if ($bigBox == 0) {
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
        $count = 0;

        foreach ($this->deliveries as $delivery) {
            $count += BulkOutboundOrderDeliveryBox::where('delivery_id', $delivery->id)->count();
        }

        if ($state == static::STATE_WAITING_FOR_CONFIRM_SUB_BOX && $count == 0) {
            $this->runEvent('revert_sub_box');
        }
    }

    public function subBoxes()
    {
        $deliveries = $this->deliveries;

        // 获取包材（箱子）体积
        $packages = [];
        $packingMaterialList = PackingMaterial::query()->where('currency', $this->currency)->get();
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

        // $largestPackage = current($packages);

        try {
            DB::transaction(
                function () use ($deliveries, $packages) {
                    $rows = [];
                    foreach ($deliveries as $delivery) {
                        BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                        BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
                        $items = $delivery->items;

                        foreach ($items as $item) {
                            //计算商品总体积
                            $row['commodity_id'] = $item->commodity->id;
                            $row['delivery_id'] = $delivery->id;
                            $row['count'] = $item->count;
                            $row['weight'] = $item->getWeightAttribute();
                            $row['height'] = $item->height;
                            $row['width'] = $item->width;
                            $row['length'] = $item->length;
                            $row['volume'] = sprintf("%.2f", $row['length'] * $row['width'] * $row['height'] * $row['count']); //总体积
                            $row['id'] = SnowflakeService::getInstance()->snowflake->id();
                            $rows[] = $row;
                        }
                    }
                    BulkOutboundOrderDeliveryTempItem::insert($rows);  // 建立临时分箱产品数据

                    $this->autoSubbox($packages, $deliveries, 'large');

                    foreach ($deliveries as $delivery) {
                        BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->chunk(
                            100,
                            function ($boxes) use ($delivery) {
                                $deliverBoxes = [];
                                $itemsData = [];
                                foreach ($boxes as $box) {
                                    $meta = json_decode($box->meta);

                                    $weight = 0;
                                    foreach ($meta as $val) {
                                        $weight = $weight + $val->weight;
                                    }

                                    $package = PackingMaterial::find($box->packing_material_id);
                                    if ($package) {
                                        $packageWeight = $weight + $package->weight;
                                        $packing_material_id = $package->id;
                                    } else {
                                        $packageWeight = $weight;
                                        $packing_material_id = null;
                                    }

                                    $deliverBoxId = SnowflakeService::getInstance()->snowflake->id();
                                    $deliverBoxes[] = [
                                        'id' => $deliverBoxId,
                                        'delivery_id' => $delivery->id,
                                        'packing_material_id' => $packing_material_id,
                                        'type' => 'box',
                                        'weight' => $packageWeight,
                                        'created_at' => Carbon::now(),
                                        'updated_at' => Carbon::now(),
                                    ];
                                    // $deliverBox = BulkOutboundOrderDeliveryBox::create([
                                    //     'delivery_id' => $delivery->id,
                                    //     'packing_material_id' => $packing_material_id,
                                    //     'type' => 'box',
                                    //     'weight' => $packageWeight
                                    // ]);

                                    foreach ($meta as $val) {
                                        $r['commodity_id'] = $val->commodity_id;
                                        $r['box_id'] = $deliverBoxId;
                                        $r['count'] = $val->count;
                                        $r['created_at'] = Carbon::now();
                                        $r['updated_at'] = Carbon::now();
                                        $r['id'] = SnowflakeService::getInstance()->snowflake->id();
                                        $itemsData[] = $r;
                                    }
                                }
                                BulkOutboundOrderDeliveryBox::insert($deliverBoxes);
                                BulkOutboundOrderDeliveryBoxItem::insert($itemsData);
                            }
                        );
                        BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                        BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
                    }
                }
            );
            if (in_array($this->type, BulkOutboundOrder::typesForScan())) {
                if ($this->boxes->count() > 0) {
                    throw new LogicException('该订单类型只能创建一个箱子。');
                }
            }
        } catch (Exception $exception) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $exception->getMessage());

            foreach ($deliveries as $delivery) {
                BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
            }
        } catch (\Error $error) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $error->getMessage());

            foreach ($deliveries as $delivery) {
                BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
            }
        }
    }

    public function autoSubbox($packages, $deliveries, $type)
    {
        foreach ($deliveries as $delivery) {
            $commodites = BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)
                ->where('count', '>', 0)
                ->orderBy('volume', 'desc')
                ->count();
            if ($commodites == 0) {
                continue;
            }
            $this->fillboexes($delivery->id, $packages, $type, $delivery->sub_box_type);
        }
    }

    public function fillboexes($deliveryId, $packages, $type, $sub_box_type)
    {
        $commodites = BulkOutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
            ->where('count', '>', 0)
            ->orderBy('volume', 'desc')
            ->get()
            ->toArray();

        if (!empty($commodites)) {
            $flag = 0;
            foreach ($commodites as $key => $commodity) {
                if ($commodity['count'] == 0) {
                    continue;
                }

                $number = $this->calFillNumber($packages, $commodity, count($commodites), $type);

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
                        $box['delivery_id'] = $commodity['delivery_id'];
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
                    BulkOutboundOrderDeliveryTempBox::insert($boxes);
                    BulkOutboundOrderDeliveryTempItem::where('id', $commodity['id'])
                        ->update(['count' => $commodity['count']]);
                    continue;
                }

                //查找是否有未分完的箱子 如果没有则新开一个箱子
                $box = BulkOutboundOrderDeliveryTempBox::where('status', 0)->where('delivery_id', $deliveryId)->first();

                if (!$box) {
                    $meta = [];

                    $box['delivery_id'] = $commodity['delivery_id'];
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
                    BulkOutboundOrderDeliveryTempBox::create($box);
                    //扣除已分箱的数量

                    BulkOutboundOrderDeliveryTempItem::where('id', $commodity['id'])->update(['count' => $commodity['count'] - $count]);

                    break;
                } else {
                    if ($box->box_number > 0 && $sub_box_type == 1) {
                        $boxItem = BulkCommodity::find($box->commodity_id);
                        $commodites = BulkOutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
                            ->where('count', '>', 0)
                            ->orderBy('volume', 'asc')
                            ->get()
                            ->toArray();

                        foreach ($commodites as $item) {
                            $result = $this->calculatecBoxSize($boxItem, $item);
                            if ($result) {
                                $itemNumber = min($box->box_number, $item['count']);
                                $box->box_number = $box->box_number - $itemNumber;
                                $boxMeta = json_decode($box->meta);

                                $boxMeta[] = [
                                    'commodity_id' => $item['commodity_id'],
                                    'count' => $itemNumber,
                                    'weight' => round($itemNumber * $item['weight'], 2)
                                ];

                                $box->meta = json_encode($boxMeta);
                                $box->status = $box->box_number == 0 ? 1 : 0;
                                $box->save();

                                BulkOutboundOrderDeliveryTempItem::where('id', $item['id'])->update(['count' => $item['count'] - $itemNumber]);
                            }

                            if ($box->status == 1) {
                                $flag = 0;
                                break;
                            }
                        }
                    }

                    //如果箱子是大箱子并且空间已经用完则删除箱子重新分箱
                    if ($box->packing_material_id == 3 && $box->status == 0) {
                        $boxMeta = json_decode($box->meta);

                        foreach ($boxMeta as $bm) {
                            $bTempItem = BulkOutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
                                ->where('commodity_id', $bm->commodity_id)->first();
                            if ($bTempItem) {
                                $bTempItem->count = $bTempItem->count + $bm->count;
                                $bTempItem->save();
                            }
                        }

                        $box->delete();
                        $flag = 1;
                        break;
                    } else {
                        $box->status = 1;
                        $box->save();
                        $flag = 0;
                        break;
                    }
                }
            }

            if ($flag) {
                $this->fillboexes($deliveryId, $packages, 'medium', $sub_box_type);
            } else {
                $this->fillboexes($deliveryId, $packages, 'large', $sub_box_type);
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

    public function calculateTotalVolume()
    {
        $volume = 0;

        foreach ($this->deliveryBoxes() as $box) {
            $volume += $box->calculateTotalVolume();
        }

        return $volume;
    }

    public function findPackage($packages, $volume, $items)
    {
        foreach ($packages as $package) {
            if (count($items) == 1) {
                //计算利用率
                $used = sprintf("%.2f", ($volume / $package['volume']) * 100);
                if ($used >= 80) {
                    return $package[1];
                }
            }

            return $package[0];
        }

        return null;
    }


    public function markBarcodesToPDFByKafka()
    {

        $dataId = $this->id;
        $orderId = $this->orderId;
        \App\Helper::writeLog("kafka_bulk_box_add_watermark", "dataid : {$dataId} , order id : {$orderId} start");

        //箱子总数
        $boxCount = count($this->deliveryBoxes());
        \App\Helper::writeLog("kafka_bulk_box_add_watermark", "delivery box count:{$boxCount}");

        if ($boxCount == 0) {
            \App\Helper::writeLog("kafka_bulk_box_add_watermark", "error : box count is 0 , back to draft");
            throw new LogicException("确认失败，未找到订单的箱子信息");
        }

        $boxSkiped = 0; // 跳过的箱子数

        $boxLabels = [];

        foreach ($this->deliveryBoxes() as $box) {
            $pdfUrl = $box->getLabelImageUrl('pdf');

            $text = [];
            foreach ($box->items as $item) {
                $text[] = $item->commodity->barCode . " * " . $item->count;
                $text[] = $item->commodity->SKU . " * " . $item->count;
                $text[] = $item->deliveryItem()->getLabelContainers();
            }
            $watermarkText = trim(implode("\n", $text), "\n");

            $boxLabels[] = ['id' => $box->id, 'pdf' => $pdfUrl, 'watermarkText' => $watermarkText];
        }

        foreach ($boxLabels as $label) {
            list($boxId, $pdfUrl, $watermarkText) = array_values($label);

            $taskHash = hash('sha256', $pdfUrl);

            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = 'BulkOutboundOrderMarkBarcodes';
            $message['apiType'] = 'pdf-watermark';
            $message['dataId'] = $dataId;
            $message['orderId'] = $orderId;
            $message['backendTaskId'] = $this->backendTaskId;
            $message['boxCount'] = $boxCount;
            $message['ids'] = $boxId;
            $message['fileUrls'] = [$pdfUrl];
            $message['watermark'] = [
                'type' => 'text',
                'text' => $watermarkText,
                'x' => 0,
                'y' => 0,
                'pos' => ['ne', 'sw'],
                "size" => 6,
                "color" => "black",
                "lineHeight" => 6,
                "opacity" => 1 //透明度
            ];

            AdminBulkOutboundOrderMarkBarcodes::dispatch($message);
            AdminBulkOutboundOrderMarkBarcodesTimeout::dispatch($message);
            \App\Helper::writeLog("kafka_bulk_box_add_watermark", "box id:{$boxId} dispatched");
        }
        Redis::set('bulk_outbound_order_watermark_counter_' . $orderId, $boxSkiped);

        return $boxCount;
    }


    public function markBarcodesToPDF()
    {
        $this->markBarcodesToPDFByKafka();
        return;
    }

    // IChargeable implements
    public function charge()
    {
        if (!isset($this->priceTable['sum'])) {
            throw new LogicException(__("exceptions.invalid-order-price"));
        }

        if ($this->state == static::STATE_CHARGING) {
            throw new LogicException('订单扣费中，无法重复扣费');
        }

        if (!$this->canRunEvent('run_charge')) {
            throw new LogicException('订单不是等待发货或未扣费状态, 无法扣费..');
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
        Helper::WriteLog('charging_queue', '[runCharge] Start OrderId: ' . $this->orderId);

        DB::transaction(
            function () {
                if (!isset($this->priceTable['sum'])) {
                    throw new LogicException('订单无法计算价格');
                }

                if (!$this->canRunEvent('deduce_success')) {
                    throw new LogicException('订单不是等待发货或未扣费状态, 无法扣费...');
                }

                // 保存计费价目明细、保存PriceTable、减库存
                Helper::WriteLog('charging_queue', '[runCharge] DeduceSuccess OrderId: ' . $this->orderId);
                $this->runEvent('deduce_success');

                // 保存价目明细
                Helper::WriteLog('charging_queue', '[runCharge] DoCharge OrderId: ' . $this->orderId);
                $chargeManager = $this->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id,]);
                if ($chargeManager->validate()) {
                    $chargeManager->doCharge();
                }
                Helper::WriteLog('charging_queue', '[runCharge] SendMessage OrderId: ' . $this->orderId);
            }
        );

        // 推荐奖励
        $this->user->sendRecommendRewardIfNeeded();
        MessageHelper::createBulkOutboundOrderShippedMessage($this->user_id, $this->getOrderId(), $this->warehouse_id);

        Helper::WriteLog('charging_queue', '[runCharge] End OrderId: ' . $this->orderId);
    }

    // IChargeable implements
    public function saveChargedMeta($meta)
    {
        $this->charged_meta = json_encode($meta);
        $this->save();
    }

    // 扣减库存
    public function deduceInventory()
    {
        foreach ($this->deliveries as $deliveryIndex => $delivery) {
            foreach ($delivery->items as $item) {
                $manager = $item->getInventoryManager();
                $manager->setMeta(['order_id' => $this->getOrderId()]);
                $manager->setExternalData($deliveryIndex);
                $manager->doInventory();
            }
        }

        $this->stock_sufficiency = null;
        $this->save();

        //因 20220908 backend-app#248 注释掉
        /*if ($this->source == static::SOURCE_WAYFAIR) {
            $accessData = config('services.wayfair');

            if (!isset($accessData[$this->user_id])) {
                Helper::WriteLog('zipto_sales', "[Wayfair] " . $this->user_id . " not found");
                return;
            }

            if (!$this->sales_order_meta) {
                Helper::WriteLog('zipto_sales', "[Wayfair] " . $this->sales_order_meta . " not found");
                return;
            }

            Helper::WriteLog('zipto_sales', "[Wayfair] " . json_encode($accessData) . " send notification");
            $wayfairService = new WayfairService($accessData[$this->user_id]['client_id'], $accessData[$this->user_id]['client_secret']);
            $wayfairService->sendShipNotification(json_decode($this->sales_order_meta, true));
        }*/
    }

    //保存价格表
    public function savePriceTable()
    {
        $this->price_table = $this->getPriceTable();
        $this->save();
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table, [$this->state => Carbon::now()]);
        $this->save();
    }

    public function chargeItems()
    {
        return $this->getChargeManager()->chargeItemsSelected();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = $this->chargeItemsMap()[$this->type];
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }

    protected function chargeItemsMap()
    {
        return [
            static::TYPE_TRANSFER => new Services\Charge\Manager\BulkOrderTransferManager($this),
            static::TYPE_CUSTOMER_LABEL => new Services\Charge\Manager\BulkOrderCustomerLabelManager($this),
            static::TYPE_BILL_TO_THIRD => new Services\Charge\Manager\BulkOrderBillToThirdManager($this),
            static::TYPE_VC => new Services\Charge\Manager\BulkVCOrderManager($this),
        ];
    }

    // 大宗运费折扣
    public function getShippingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $this->getShippingChannelKey()
        );
    }

    // 大宗处理费折扣
    public function getProcessingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗包材费折扣
    public function getPackageChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗自提费折扣
    public function getPickupSelfChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::NAME_PICKUP_SELF,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    // 大宗换标费折扣
    public function getChangeBarcodeChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->warehouse_id,
            UserPanelService::NAME_CHANGE_BARCODE,
            UserPanelService::TYPE_BULK_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
    }

    public function deduceMessage()
    {
        return '大宗订单' . $this->getOrderId() . '扣费';
    }

    // 检查packing slip是否都上传了
    public function checkPackingSlip()
    {
        $shipping_channel_keys = [];
        foreach ($this->deliveries as $index => $delivery) {
            try {
                $delivery->checkPackingSlip();
                $shipping_channel_keys[] = $delivery->getShippingChannelKey();
                $delivery->checkShip();
                if ($delivery->isCustomChannel()) {
                    $orderAmount = $this->price_table['sum'];
                    $balance = $this->user->getUserForPanelForCurrency($this->currency)['balance'];
                    MessageHelper::createBulkOutboundOrderReadyShippedMessage($this->user_id, $this->getOrderId(), $orderAmount, $balance, $this->warehouse_id);
                }
            } catch (LogicException $exception) {
                throw new LogicException('发货信息' . ($index + 1) . $exception->getMessage());
            }
        }
        // 只能是一个发货渠道
        if (count(array_unique($shipping_channel_keys)) > 1) {
            throw new LogicException('所有发货单需要统一渠道');
        }
    }

    public function checkForcePackingSlip()
    {
        if (static::TYPE_VC === $this->type) {
            $errors = [];
            foreach ($this->deliveries as $index => $delivery) {
                if (strlen($delivery->packing_slip_url) < 1) {
                    //$errors[] = '发货信息' . ($index + 1);
                    $errors[] = '发货信息' . ($index + 1) . '未上传箱唛';
                }
            }
            if (!empty($errors)) {
                /*$msg = '以下箱唛未上传: ';
                foreach ($errors as $e) {
                    $msg .= $e.', ';
                }
                $msg = rtrim(rtrim($msg), ',');*/
                $msg = join('; ', $errors);
                throw new LogicException($msg);
            }
        }
    }

    public static function calcOrderId($user_id)
    {
        $today = date('ymd');
        $namespace = 'bulk_order' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);

        return static::getOrderIdPrefix() . $user_id . $today . $id;
    }

    public function getLabel()
    {
        foreach ($this->deliveries as $deliveryIndex => $delivery) {
            try {
                $delivery->getLabel();
            } catch (LogicException $exception) {
                throw new LogicException(
                    __(
                        "exceptions.delivery-error",
                        [
                            'deliveryIndex' => ($deliveryIndex + 1),
                            'message' => $exception->getMessage()
                        ]
                    )
                );
            }
        }
    }

    public function validateLable()
    {
        if (!$this->canGetLabel()) {
            foreach ($this->deliveries as $deliveryIndex => $delivery) {
                foreach ($delivery->boxes as $box) {
                    //                    if (!Helper::isAPIV2PassValidateTrackingAndLabelUser() && strlen($box->label_image_url) < 1) {
                    if (strlen($box->label_image_url) < 1) {
                        throw new LogicException('请上传Tracking为 ' . $box->tracking_no . ' 的箱子的Label');
                    }
                }
            }
        }
    }

    public function autoGetLable()
    {
        if (!$this->canGetLabel()) {
            return true;
        }

        $count = 0;
        foreach ($this->deliveries as $deliveryIndex => $delivery) {
            try {
                if (($delivery->isUPSChannel() || $delivery->isFedExChannel()) && !$delivery->isCustomChannel()) {
                    $delivery->getLabel();
                    $count++;
                } elseif ($delivery->isCustomChannel()) {
                    $bool = $delivery->boxes->every(
                        function ($value, $key) {
                            return $value->tracking_no;
                        }
                    );
                    if ($bool) {
                        $count++;
                    }
                }
            } catch (LogicException $exception) {
                throw new LogicException(
                    __(
                        "exceptions.delivery-error",
                        [
                            'deliveryIndex' => ($deliveryIndex + 1),
                            'message' => $exception->getMessage()
                        ]
                    )
                );
            }
        }

        if (count($this->deliveries) == $count) {
            return true;
        }

        return false;
    }

    public function trackings($insertBr = false, $brCount = 2, array $forceInputArr = null)
    {
        $s = [];

        if (!is_null($forceInputArr)) {
            $boxes = $forceInputArr;
        } else {
            $boxes = $this->deliveryBoxes();
        }

        foreach ($boxes as $key => $box) {
            $tracking = is_object($box) ? $box->tracking_no : $box;
            $s = Helper::appendStr($s, $key, $tracking, $insertBr, $brCount);
        }

        return implode('', $s);
    }

    public function skus($insertBr = false, $brCount = 2, $withCount = false, $force = false, $forceInput = '')
    {
        $s = [];

        if ($force) {
            $deliveries = explode(",", $forceInput);
            foreach ($deliveries as $key => $sku) {
                $s = Helper::appendStr($s, $key, $sku, $insertBr, $brCount);
            }
        } else {
            foreach ($this->deliveries as $delivery) {
                $items = $delivery->items;
                foreach ($items as $key => $item) {
                    $sku = $item->commodity->SKU;
                    if ($withCount) {
                        $sku .= '*' . $item->count;
                    }
                    $s = Helper::appendStr($s, $key, $sku, $insertBr, $brCount);
                }
            }
        }

        return implode('', $s);
    }

    public function makeCachedTrackings($returnArray = false, $forceRefresh = false)
    {
        $field = static::CACHE_FIELD_TRACKINGS;
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            $trackings = '';
            foreach ($this->deliveries as $delivery) {
                foreach ($delivery->boxes as $box) {
                    if (strlen($box->tracking_no) > 0) {
                        $trackings .= $box->tracking_no . '; '; //这个格式是为了让CSV导出可以直接使用
                    }
                }
            }
            $dataCache->updateCache($field, $trackings, false);
        }

        $this->cached_trackings = $dataCache->getCache($field);
        if ($returnArray) {
            return explode('; ', rtrim($this->cached_trackings, ';'));
        }
    }

    public function makeCachedCommodities($forceRefresh = false)
    {
        $field = static::CACHE_FIELD_COMMODITIES;
        list($dataCache, $flag) = DataCaches::getRefreshFlag(static::class, $this->id, $field);
        if (false !== $flag || $forceRefresh) {
            $data = [];
            foreach ($this->deliveries as $delivery) {
                foreach ($delivery->items as $item) {
                    $data[] = [$item->commodity_id, $item->count];
                }
            }
            $dataCache->updateCache($field, $data, false);
        }

        $this->cached_commodities = $dataCache->getCache($field);
    }

    /**
     * 标记关联的机器人拣货任务为已完成
     */
    public function markRobotOrderJobTasks()
    {
        RobotOrderJobTask::orderComplete($this->id, self::class);
    }
    /**
     * 当订单删除时，取消对应的机器人拣货作业
     */
    public function cancelRobotOrderJob()
    {
        // 如果订单是 Sorting 状态
        if (self::STATE_SORTING == $this->currentState()) {
            $robotOrderJobs = RobotOrderJob::query()
                ->whereHas('tasks', function (Builder $query) {
                    $query->where([
                        ['orderable_id', $this->id],
                        ['orderable_type', self::class],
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
                BatchOutboundOrder::cancelRobotSort($robotOrderJobs);
            }
        }
    }

    /**
     * 从缓存中生成SKU的组合。（因为暂不排除SKU被改的可能，这里没做到极致的缓存，后面有需要再做。）
     *
     * @param bool $insertBr
     * @param int $brCount
     * @param bool $withCount
     */
    public function getCachedSkus($insertBr = false, $brCount = 2, $withCount = false)
    {
        $this->makeCachedCommodities();
        $ret = [];
        for ($i = 0; $i < count($this->cached_commodities); $i++) {
            list($cId, $cCount) = $this->cached_commodities[$i];
            $bulk = BulkCommodity::miniSingleton($cId);
            $sku = $bulk ? $bulk->SKU : "";
            if ($withCount) {
                $sku .= '*' . $cCount;
            }
            $ret = Helper::appendStr($ret, $i, $sku, $insertBr, $brCount);
        }
        return implode('', $ret);
    }

    /**
     * 从缓存中生成barCode的组合。（因为暂不排除barCode被改的可能，这里没做到极致的缓存，后面有需要再做。）
     * 主要仿制上面函数 getCachedSkus 的写法
     *
     * @param bool $insertBr
     * @param int $brCount
     * @param bool $withCount
     */
    public function getCachedBarCodes($insertBr = false, $brCount = 2, $withCount = false)
    {
        $this->makeCachedCommodities();
        $ret = [];
        for ($i = 0; $i < count($this->cached_commodities); $i++) {
            list($cId, $cCount) = $this->cached_commodities[$i];
            $barCode = BulkCommodity::miniSingleton($cId)->barCode;
            if ($withCount) {
                $barCode .= '*' . $cCount;
            }
            $ret = Helper::appendStr($ret, $i, $barCode, $insertBr, $brCount);
        }
        return implode('', $ret);
    }

    public function getDeliveryAttributesBy($name)
    {
        $s = [];

        foreach ($this->deliveries as $key => $delivery) {
            $v = $delivery->$name;
            $s = Helper::appendStr($s, $key, $v, false, 2);
        }

        return implode('', $s);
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

    // 订单包含的产品、产品总数
    public function commodityStorages()
    {
        $s = [];

        foreach ($this->deliveries as $delivery) {
            $items = $delivery->items;

            foreach ($items as $item) {
                if (!isset($s[$item->commodity_id])) {
                    $s[$item->commodity_id] = [
                        "commodity" => $item->commodity,
                        "sum" => $item->count,
                        "storages" => BulkWarehouseStorage::getOrderedContainers(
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
        }

        return $s;
    }

    // 订单包含的分箱后的产品，产品总数
    public function boxCommodityStorages()
    {
        $s = [];

        foreach ($this->deliveryBoxes() as $box) {
            $boxItem = [];
            $items = $box->items;
            foreach ($items as $item) {
                $deliveryItem = $item->deliveryItem();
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

    public function deliveryBoxes()
    {
        $boxes = collect([]);

        foreach ($this->deliveries as $delivery) {
            $boxes = $boxes->merge($delivery->boxes);
        }

        return $boxes;
    }

    public function countItems()
    {
        $count = 0;
        foreach ($this->deliveries as $delivery) {
            $items = $delivery->items;
            foreach ($items as $item) {
                $count = $count + $item->count;
            }
        }

        return $count;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.bulk-outbound-orders.full-access", $currentWarehouse);
    }

    public function performWarehouseHandleItems()
    {
        WarehouseHandleItem::createWarehouseHandleItem(
            $this->user_id,
            User::class,
            $this->warehouse_id,
            "bulk-outbound-orders"
        );
        foreach ($this->deliveries as $delivery) {
            foreach ($delivery->items as $item) {
                WarehouseHandleItem::createWarehouseHandleItem(
                    $item->commodity_id,
                    BulkCommodity::class,
                    $this->warehouse_id,
                    "bulk-outbound-orders"
                );
            }
        }
    }

    private function releaseEntryBox()
    {
        $boxes = BulkWarehouseEntryBox::where('order_id', $this->id)->get();
        foreach ($boxes as $box) {
            $box->holdOrder(null);
        }
    }

    private function holdEntryBox($dryHold = false)
    {
        $boxIds = $this->transportEntryBoxes();
        if ($boxIds) {
            if ($dryHold) {
                // 准备关联到当前订单的头程箱子是否已经关联到其他订单
                $box = BulkWarehouseEntryBox::whereIn('id', $boxIds)
                    ->where('order_id', '!=', $this->id)
                    ->first();
                if ($box) {
                    throw new LogicException("Warehouse entry has been used.");
                }
                return;
            }

            // 释放所有已关联当前订单的的头程箱子
            $this->releaseEntryBox();
            // 关联指定头程箱子到当前订单
            $boxes = BulkWarehouseEntryBox::whereIn('id', $boxIds)->get();
            foreach ($boxes as $box) {
                $box->holdOrder($this->id);
            }
        }
    }

    public static function waitShipCount($userId, $commodityIds, $warehouseId = null)
    {
        $data = (new self())->setTable('bo')->from('bulk_outbound_orders as bo')
            ->leftJoin('bulk_outbound_order_deliveries as d', 'd.order_id', '=', 'bo.id')
            ->leftJoin('bulk_outbound_order_delivery_items as i', 'i.delivery_id', '=', 'd.id')
            ->where('bo.user_id', $userId)
            ->where('bo.state', 'waiting_for_ship')
            ->when(
                $warehouseId,
                function ($query) use ($warehouseId) {
                    $query->where('bo.warehouse_id', $warehouseId);
                }
            )
            ->whereIn('i.commodity_id', $commodityIds)
            ->groupBy('i.commodity_id', 'bo.warehouse_id')
            ->selectRaw('sum(i.count) stock, i.commodity_id  commodity_id,bo.warehouse_id')
            ->get();

        $res = [];
        foreach ($data as $val) {
            $res[$val['warehouse_id']][$val['commodity_id']] = $val['stock'];
        }
        return $res;
    }

    /**
     * 历史订单：如果一个订单有多个box，其中有tracking不相同的box。
     * 对于这种订单就不能够扫描发货，保留在订单列表中发货和确认发货的按钮，告诉host按以前的操作来发货。
     */
    public function scanTypeButIgnore($boxes = null)
    {
        $ret = false;
        if (
            in_array($this->type, static::typesForScan())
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

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        // 业务删除时，标明业务结束
        self::observe(CommodityMergeBuCreatedObserver::class);

        self::creating(
            function (BulkOutboundOrder $model) {
                $model->holdEntryBox(true);

                $model->orderId = self::calcOrderId($model->user_id);

                if ($model->erp_name) {
                    $order = BulkOutboundOrder::where('erp_name', $model->erp_name)->where('erp_order_id', $model->erp_order_id)->first();
                    if ($order) {
                        throw new LogicException("{$model->erp_name} ref_no {$model->erp_order_id} exists. corresponding zipto order id {$order->orderId}.");
                    }
                }
            }
        );

        self::updating(
            function (BulkOutboundOrder $model) {
                $model->holdEntryBox(true);
            }
        );

        self::deleting(
            function (BulkOutboundOrder $model) {
                foreach ($model->deliveries as $delivery) {
                    $channel = $delivery->getShippingChannel();
                    foreach ($delivery->boxes as $box) {
                        if ($box->meta['ups_label'] ?? false) {
                            $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                            $api = $delivery->getChannelApi($channel, $adapter);
                            $api->voidShipping();
                        }
                    }
                }
                SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_BULK_ORDER_CHANGE_STATE);
                // 作废订单 释放占用数量
                $model->freeStockSufficiency();
                $model->cancelBackLog();

                // 取消对应的机器人拣货作业
                $model->cancelRobotOrderJob();
            }
        );

        self::created(
            function (BulkOutboundOrder $model) {
                $model->holdEntryBox();
            }
        );

        self::updated(
            function (BulkOutboundOrder $model) {
                $model->holdEntryBox();
            }
        );

        self::deleted(
            function (BulkOutboundOrder $model) {
                $model->releaseEntryBox();
            }
        );

        self::observe(UserDisableObserver::class);
    }

    public function getHandleData($orderIds, &$handleData)
    {
        // 批量去查询 delivery
        $deliveryBatch = BulkOutboundOrderDelivery::query()
            ->whereIn('order_id', $orderIds)
            ->with([
                'shipTo',
                'items',
                'items.commodity',
                'boxes.items.commodity'
            ])
            ->get()
            ->groupBy('order_id');

        foreach ($deliveryBatch as $orderId => $deliveries) {
            $handleData[$orderId]['weight'] = $deliveries->pluck('boxes')->flatten()->sum('weight');
            $handleData[$orderId]['postal_code'] = $deliveries->first()->shipTo->postal_code ?? 0;
            $handleData[$orderId]['tracking'] = $deliveries->pluck('boxes')->flatten()->reduce(function ($carry, $box) {
                return $box->tracking_no ? $carry . $box->tracking_no . "; " : $carry;
            }, '');
            $handleData[$orderId]['skus'] = $deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                return $carry . $item->commodity->SKU . "*" . $item->count . "; ";
            }, '');
            $handleData[$orderId]['barcodes'] = $deliveries->pluck('items')->flatten()->reduce(function ($carry, $item) {
                return $carry . $item->commodity->barCode . "*" . $item->count . "; ";
            }, '');
            $handleData[$orderId]['reference_1'] = $deliveries->pluck('reference_1')->reduce(function ($carry, $item) {
                return $item ? $carry . $item . "; " : $carry;
            }, '');
            $handleData[$orderId]['reference_2'] = $deliveries->pluck('reference_2')->reduce(function ($carry, $item) {
                return $item ? $carry . $item . "; " : $carry;
            }, '');
        }
    }
}
