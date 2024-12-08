<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Observers\UserDisableObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Charge\IChargeable;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Scopes\BulkOrderTypeScope;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Notify\Feishu;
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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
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
 * @property      mixed|null $commodity_id_with_counts.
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
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderDeliveryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read int|null $deliveries_count
 * @property-read mixed $actions
 * @property-read mixed $order_price_table
 * @property-read mixed $show_state
 * @property mixed $scan_type_but_ignore
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderDeliveryItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User|null $user
 */
class BulkOutboundOrder extends OutboundOrder implements Auditable, IChargeable
{
    private static $deliveryOrderMap = [];
    protected $table = 'outbound_orders';

    public function getOrderType()
    {
        return BulkOutboundOrder::class;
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
                'from' => [static::STATE_CONFIRMING, static::STATE_WAITING_FOR_SORT, static::STATE_ACCOUNTING_INVENTORY],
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
                    MessageHelper::createBulkOutboundOrderSubBoxMessage($this->user_id, $this->getOrderId(), $this->warehouse_id);
                }
            ],
            [
                'name' => 'revert_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'after' => function () {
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
                    MessageHelper::createBulkOutboundOrderReadyShippedMessage($this->user_id, $this->getOrderId(), $this->price_table['sum'], $balance, $this->warehouse_id);
                }
            ],
            [
                'name' => 'check_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_UNCHARGED,
                'before' => function () {
                },
                'after' => function () {
                }
            ],
            [
                'name' => 'check_revert',
                'from' => static::STATE_UNCHARGED,
                'to' => static::STATE_SORTED,
                'after' => function () {
                    if ($this->order_type == BulkOutboundOrder::TYPE_TRANSFER) {
                        // 批量中转的订单撤回到 等待发货
                        $this->state = BulkOutboundOrder::STATE_WAITING_FOR_SHIP;
                    }
                    $this->scan_order_at = null;
                    $this->save();
                },
            ],
            [
                'name' => 'deduce_failed',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_SORTED],
                'to' => static::STATE_UNCHARGED,
                'after' => function () {
                }
            ],
            [
                'name' => 'deduce_success',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_SORTED, static::STATE_UNCHARGED, static::STATE_CHARGING],
                'to' => static::STATE_FINISHED,
                'before' => function () {
                    $this->savePriceTable();
                    $this->deduceInventory();
                },
                'after' => function () {
                    // 标记关联的机器人任务已出库
                    $this->markRobotOrderJobTasks();
                }
            ],
            [
                'name' => 'run_charge',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_SORTED, static::STATE_UNCHARGED],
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

    protected $appends = [
        'custom_channel' //是否自提
    ];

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

    public function setPrintedState()
    {
        if (
            in_array(
                $this->order_type,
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


    public static function deliveryOrderMap($deliveryId)
    {
        if (!isset(static::$deliveryOrderMap[$deliveryId])) {
            $de = OutboundOrderDelivery::find($deliveryId);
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

    public function canDelete()
    {
        return !in_array($this->state, static::canNotDeleteStates()) ||
            $this->canDeleteNoPrint();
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
            $this->order_type,
            [
                static::TYPE_BILL_TO_THIRD,
                static::TYPE_CUSTOMER_LABEL
            ]
        ) && empty($this->last_printed_at) && in_array(
            $this->state,
            [
                static::STATE_DRAFT,
                static::STATE_SORTED,
            ]
        );
    }

    public function canAdminDelete()
    {
        return !in_array($this->state, static::adminCanNotDeleteStates());
    }


    public function getOrderPriceTableAttribute()
    {
        return $this->userViewPriceTable();
    }

    public function getCustomChannelAttribute()
    {
        if ($this->order_type == self::TYPE_VC) {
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

        if ($this->state == static::STATE_WAITING_FOR_SORT && !$this->isTemuOrder()) {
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

        if ($this->canDelete() && !$this->isTemuOrder()) {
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
//        if ($this->isState(static::STATE_WAITING_FOR_SUB_BOX)) {
//            $actions[] = 'sub-box';
//        }
//
//        if ($this->isState(static::STATE_WAITING_FOR_TRACKING) || $this->isState(static::STATE_WAITING_FOR_SHIP)) {
//            $actions[] = 'edit-tracking';
//        }
//
//        if ($this->isState(static::STATE_UNCHARGED)) {
//            $actions[] = 'charging';
//        }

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
            // $this->runEvent('waiting_for_ship_confirm');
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
    public function runCharge()
    {
        Helper::WriteLog('charging_queue', '[runCharge] Start OrderId: ' . $this->orderId);

        DB::transaction(
            function () {
                if (!isset($this->priceTable['sum'])) {
                    throw new LogicException('订单无法计算价格');
                }

                if (!$this->canRunEvent('deduce_success')) {
                    throw new LogicException('订单不是已分拣，等待发货或未扣费状态, 无法扣费...');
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
                OutboundOrderPickingBatch::cancelRobotSort($robotOrderJobs);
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
            $bulk = Commodity::miniSingleton($cId);
            $sku = $bulk ? $bulk->SKU : "";
            if ($withCount) {
                $sku .= '*' . $cCount;
            }
            $ret = Helper::appendStr($ret, $i, $sku, $insertBr, $brCount);
        }
        return implode('', $ret);
    }


    /**
     * @param $name
     * @return string
     * @deprecated
     */
    public function getDeliveryAttributesBy($name)
    {
        \App\Helper::deprecatedLog('BulkOutboundOrder::getDeliveryAttributesBy');
        $s = [];

        foreach ($this->deliveries as $key => $delivery) {
            $v = $delivery->$name;
            $s = Helper::appendStr($s, $key, $v, false, 2);
        }

        return implode('', $s);
    }



    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.outbound-orders.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();
//        self::currencyBoot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        static::addGlobalScope(new BulkOrderTypeScope());
        // 业务删除时，标明业务结束
        self::observe(CommodityMergeBuCreatedObserver::class);

        self::creating(
            function (BulkOutboundOrder $model) {
                $model->holdEntryBox(true);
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


    /**
     * items
     * @return MorphMany|HasManyThrough
     */
    public function items()
    {
        return $this->hasManyThrough(OutboundOrderDeliveryItem::class, OutboundOrderDelivery::class, 'order_id', 'delivery_id');
    }

    public function calculateTotalVolume()
    {
        $volume = 0;

        foreach ($this->deliveryBoxes() as $box) {
            $volume += $box->calculateTotalVolume();
        }

        return $volume;
    }

    /**
     * 是否允许修改地址
     * 目前仅批量转运使用，其他情况待扩展
     */
    public function canChangeAddress()
    {
        // https://github.com/zipto/backend-app/issues/3242
        if ($this->order_type == self::TYPE_TRANSFER) {
            if ($this->currentState() == self::STATE_WAITING_FOR_TRACKING) {
                // 判断 delivevery 是否是 FedEx 或 Ups，若是，且 delivery 下的 box 的 label_image_url 有值，则不允许修改地址
                foreach ($this->deliveries as $delivery) {
                    if ($delivery->isFedExChannel() || $delivery->isUPSChannel()) {
                        foreach ($delivery->boxes as $box) {
                            if ($box->label_image_url) {
                                return false;
                            }
                        }
                    }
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
}
