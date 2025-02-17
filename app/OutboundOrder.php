<?php

namespace App;

use App\Exceptions\ChargeException;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Http\Controllers\Admin\ScanOrderController;
use App\Interfaces\PrintAble;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\Models\OutboundOrderLogistics;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\WarehouseStorageTask;
use App\Observers\UserDisableObserver;
use App\Observers\ValidationTrackingObserver;
use App\Services\BackendTask\BackendTaskService;
use App\Services\Charge\IChargeable;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\GeneralParameterValidation\GeneralParameterValidationTrait;
use App\Services\Lock\LockDefine;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Services\UserPanel\UserPanelService;
use Carbon\Carbon;
use DNS1D;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Mockery\Exception;
use OwenIt\Auditing\Contracts\Auditable;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;

/**
 * App\OutboundOrder
 * @property int $id
 * @property bool|null $stock_sufficiency
 * @property mixed|null $dhl_packing_is_closeout
 * @property mixed|null $dhl_packing_id
 * @property mixed|null $dhl_packing_request_id
 * @property string $sufficiency
 * @property \App\Warehouse $warehouse
 * @property array|null $state_table
 * @property Collection|MorphMany|HasManyThrough $deliveryItems
 * @property Collection $items
 * @protected int $item_count
 * @property      string|null $scan_order_at
 * @package App
 */
class OutboundOrder extends ShippingOrder implements PrintAble, Auditable, IChargeable
{
    protected $table = 'outbound_orders';

    public function getOrderType()
    {
        return OutboundOrder::class;
    }
    protected $dates = [
        'robot_pick_failed_at',
    ];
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
            static::STATE_WAITING_FOR_SUB_BOX,
            static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            static::STATE_WAITING_FOR_PACKING_SLIP,
            static::STATE_WAITING_FOR_TRACKING,
            static::STATE_WAITING_FOR_SHIP,
            static::STATE_WAITING_FOR_MEASUREMENT, // 待几何测量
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
                'from' => [static::STATE_SORTED, static::STATE_WAITING_FOR_MEASUREMENT],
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
                'from' => [static::STATE_SORTED, static::STATE_UNCHARGED, static::STATE_WAITING_FOR_MEASUREMENT],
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
            static::TYPE_VC,
        ];
    }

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
    public function deliveries()
    {
        return $this->hasMany(OutboundOrderDelivery::class, 'order_id')->orderBy('id');
    }

    /**
     * @return HasManyThrough
     */
    public function boxes()
    {
        return $this->hasManyThrough(OutboundOrderDeliveryBox::class, OutboundOrderDelivery::class, 'order_id', 'delivery_id')->orderBy('id', 'asc');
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
     * @return MorphMany|HasManyThrough
     */
    public function items()
    {
        return $this->morphMany(OrderItem::class, 'orderable');
    }

    /**
     * 大宗订单的 deliveryItems 关联
     * @return MorphMany|HasManyThrough
     */
    public function deliveryItems()
    {
        return $this->hasManyThrough(OutboundOrderDeliveryItem::class, OutboundOrderDelivery::class, 'order_id', 'delivery_id');
    }


    public function deliveryBoxes()
    {
        $boxes = collect([]);

        foreach ($this->deliveries as $delivery) {
            $boxes = $boxes->merge($delivery->boxes);
        }

        return $boxes;
    }


    /** ------------ 关联数据结束 -------------- */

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
        if ($this->isBulkOrder()) {
            return $this->deliveryItems->sum('count');
        }
        return $this->items->sum('count');
    }

    /**
     * Temu 小包订单
     */
    public function temuBatchOrder(): HasOne
    {
        // 必要校验：如果是大宗订单，应当查不到对应的 TemuQueryBatchOrderList。
        // 而且也应当不会调用到这个方法，所以抛出异常
        if ($this->isBulkOrder()) {
            Feishu::sendNotifyText("订单 {$this->orderId} 是大宗订单, 但是调用了 temuBatchOrder() 方法");
            throw new LogicException("订单 {$this->orderId} 是大宗订单, 没有对应的 TemuQueryBatchOrderList");
        }
        return $this->hasOne(TemuQueryBatchOrderList::class, 'outbound_order_id');
    }

    /**
     * Temu 大宗订单
     */
    public function temuBulkBatchOrder(): HasOne
    {
        // 必要校验：如果是小包订单，应当查不到对应的 TemuQueryBulkBatchOrderList
        // 而且也应当不会调用到这个方法，所以抛出异常
        if ($this->isSmallOrder()) {
            Feishu::sendNotifyText("订单 {$this->orderId} 是小包订单, 但是调用了 temuBulkBatchOrder 方法");
            throw new LogicException("订单 {$this->orderId} 是小包订单, 没有对应的 TemuQueryBulkBatchOrderList");
        }
        return $this->hasOne(TemuQueryBulkBatchOrderList::class, 'bulk_outbound_order_id');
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

    public function canDelete()
    {
        return in_array($this->state, static::canDeleteStates())
            && is_null($this->deleted_at);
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

        if ($this->canDuplicate()) {
            $actions[] = 'duplicate';
        }

        if ($this->isBulkOrder()) {
            $actions = array_merge($actions, ['edit-mark']);
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirm') {
                $actions = array_merge($actions, ['edit', 'confirm']);
            }
        } elseif ($this->isUserConfirmedState() || in_array($this->state, [static::STATE_SORTED, static::STATE_UNCHARGED])) {
            // 小包订单
            // 去掉渠道显性判断 USPS_FC_PACKAGE 1. 是否可以退回草稿 否
            // 去掉渠道显性判断 USPS_PM 4. 是否可以退回草稿 否
            // 去掉渠道显性判断 USPS_PM_FR_LB 1. 是否可以退回草稿 否
            if ($channel && $channel->canCancelConfirm() && $this->state == static::STATE_WAITING_FOR_SORT && !$this->isTemuOrder()) {
                $actions[] = 'cancel-confirm';
            } elseif ($this->isBulkOrder() && $this->state == static::STATE_WAITING_FOR_SORT && !$this->isTemuOrder()) {
                $actions[] = 'cancel-confirm';
            }
        }

        if ($this->canDelete() && !$this->isTemuOrder()) {
            $actions[] = 'delete';
        }

        if ($this->isSmallOrder() && $this->isUserDefinedChannelOrder()) {
            $actions[] = 'edit-tracking'; // 补充物流信息
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'to_lock_and_sort') {
                $actions = array_merge($actions, ['edit', 'confirm']);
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

        if ($this->adminCanDelete() && $backendTaskMark['action'] !== 'delete') {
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

        if ($this->isBulkOrder() && !in_array($this->state, static::adminCanNotDeleteStates()) && $backendTaskMark['action'] !== 'delete') {
            $actions[] = 'delete';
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
        if ($this->isBulkOrder()) {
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
        } else {
            parent::getLabel();
        }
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
        // 原大宗的逻辑
        if ($this->isBulkOrder()) {
            foreach ($this->deliveries as $delivery) {
                // 去掉渠道显性判断 UPS_GRD 2. 平台自提（直连）三方账号是否必填
                // 去掉渠道显性判断 FedEx_GRD 2. 平台自提（直连）三方账号是否必填
                // 去掉渠道显性判断 FedEx_GRD_LARGE 2. 平台自提（直连）三方账号是否必填
                /** @var ShippingChannel $shippingChannel */
                $shippingChannel = $delivery->getShippingChannel();

                // 验证第三方账号
                if ($shippingChannel && true === $shippingChannel->validateThirdPartyAccount($this)) { /** @phpstan-ignore-line */
                    return true;
                }
            }
            return true;
        }


        // 以下为小包的逻辑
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
            throw new LogicException(__('exceptions.shipping-channel-required'));
        }


        if ((!$scanParams || !$scanParams['weight']) && $this->package_type && !$this->actual_weight) {
            $warehouse = Warehouse::find($this->warehouse_id);
            $weight = ShippingOrder::itemsSumWeightWithPackage($this->items, $this->package_type, $warehouse);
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


    // IChargeable implements
    public function runCharge()
    {
        Helper::WriteLog('charging_queue', '[runCharge] OrderId: ' . $this->orderId);

        \DB::transaction(function () {
            $this->refresh(); // 获得最新状态
            if (!isset($this->priceTable['sum'])) {
                throw new LogicException('订单无法计算价格');
            }

            if (!isset($this->priceTable['items']) or count($this->priceTable['items']) <= 0) {
                throw new LogicException('费用信息不能为空');
            }

            if ($this->state == static::STATE_FINISHED) {
                throw new LogicException('订单已完成，无法重复扣费');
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
        if ($this->isBulkOrder()) {
            foreach ($this->deliveries as $deliveryIndex => $delivery) {
                foreach ($delivery->items as $item) {
                    $manager = $item->getInventoryManager();
                    $manager->setMeta(['order_id' => $this->getOrderId()]);
                    $manager->setExternalData($deliveryIndex);
                    $manager->doInventory();
                }
            }
        } else {
            $this->items->each(function ($item) {
                $manager = $item->getInventoryManager(
                    InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                );
                $manager->setExternalData(['warehouse_id' => $this->warehouse_id]);
                $manager->setMeta('出库单单号：' . $this->orderId);
                $manager->doInventory();
            });
        }

        $this->stock_sufficiency = null;
        $this->save();
    }

    public function chargeItems()
    {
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
            static::TYPE_VC,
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

        $labelImage = $imageUrl;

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

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            'admin.outbound-orders.full-access',
            $currentWarehouse
        );
    }

    /**
     * @return void
     * @throws LogicException
     */
    public function performWarehouseHandleItems()
    {
        DataScopePermission::createWarehouseHandleItem(
            $this->user_id,
            User::class,
            $this->warehouse_id,
            'outbound-orders'
        );

        foreach ($this->items as $item) {
            DataScopePermission::createWarehouseHandleItem(
                $item->commodity_id,
                Commodity::class,
                $this->warehouse_id,
                'outbound-orders'
            );
        }

        foreach ($this->deliveries as $delivery) {
            foreach ($delivery->items as $item) {
                DataScopePermission::createWarehouseHandleItem(
                    $item->commodity_id,
                    Commodity::class,
                    $this->warehouse_id,
                    "outbound-orders"
                );
            }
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
        $this->items = $this->items->map(function ($item) use (&$skuStatus) {
            $item['area'] = $item->commodity->getOutboundArea($this->warehouse_id);
            if ($this->stock_sufficiency === false) {
                // 计算一下，如果 sorting_count + 当前需要数量 > 库存数量，那么就是缺货； 不然就显示为有货;
                // https://github.com/zipto/backend-app/issues/2426#issuecomment-2025239131
                $totalCount = $item->commodity->totalCountByWarehouse($this->warehouse_id);
                $sortingCount = $item->commodity->sortingCountByWarehouse($this->warehouse_id);
                $item['status'] = $totalCount < $sortingCount + $item->count ? OrderItem::SKU_INSUFFINCIENCY : OrderItem::SKU_SUFFINCIENCY;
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
        // 业务删除时，标明业务结束
        self::observe(CommodityMergeBuCreatedObserver::class);

        self::creating(function (OutboundOrder $model) {

            // 不能创建 vc 订单
            if ($model->order_type == BulkOutboundOrder::TYPE_VC) {
                throw new LogicException("VC order type is not supported.");
            }

            if ($model->erp_name) {
                $order = OutboundOrder::where('erp_name', $model->erp_name)->where('erp_order_id', $model->erp_order_id)->first();
                if ($order) {
                    throw new LogicException("{$model->erp_name} ref_no {$model->erp_order_id} exists. corresponding zipto order id {$order->orderId}.");
                }
            }
        });

        self::deleting(function (OutboundOrder $model) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);

            // 如果这里拿不到锁，说明正在操作库存，此时不能删除
            $lock = Cache::lock($model->getDeleteLock(), 5);
            if (!$lock->get()) {
                throw new LogicException('当前订单正在锁定库存，请稍后再作废');
            }

            // 作废订单 释放占用数量
            $model->freeStockSufficiency();
            $model->cancelBackLog();

            // 取消对应的机器人拣货作业
            $model->cancelRobotOrderJob();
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
     * 当要输出的数据有 meta 字段时
     * ResonseJson 只会输出 meta 的内容
     * 而 订单的 meta 当前只用于保存打水印前的label原始连接，无需展示给用户或者管理员
     * 所以在此重写 toArray方法，将 meta 置为 null，使得能正常输出内容
     */
    public function toArray()
    {
        $array = parent::toArray();
        $array['items'] = $this->isBulkOrder() ? $this->deliveryItems->toArray() : $this->items->toArray();
        $array['ship_to'] = $this->isBulkOrder() ? ($this->deliveries && $this->deliveries()->first() ? $this->deliveries()->first()->shipTo : null) : $this->shipTo;
        return $array;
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
        RobotOrderJobTask::orderComplete($this->id, self::class);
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

    /**
     * @param $item
     * @return string
     * @deprecated
     */
    public function getDeliveredTime($item)
    {
        \App\Helper::deprecatedLog('OutboundOrder::getDeliveredTime');
        if ($item->delivered_time) {
            $shippingChannel = \App\ShippingChannel::getFromPool(
                $item->shipping_channel_key,
                $item->user_id,
                $item->warehouse_id,
                true
            );

            // 去掉渠道显性判断 zipto_exp 1. 方法已弃用，暂不处理
            if ($shippingChannel->getAttribute('api') == 'osm' || $shippingChannel->getAttribute('api') == 'zipto_exp') {
                $arr = explode(" ", trim(strtolower($item->delivered_time)));
                $months = [
                    'january' => 1,
                    'february' => 2,
                    'march' => 3,
                    'april' => 4,
                    'may' => 5,
                    'june' => 6,
                    'july' => 7,
                    'august' => 8,
                    'september' => 9,
                    'october' => 10,
                    'november' => 11,
                    'december' => 12
                ];
                if (count($arr) == 2) {
                    if (isset($arr[0]) && isset($arr[1])) {
                        if (!isset($months[$arr[0]])) {
                            return '';
                        }
                        return rtrim($months[$arr[0]] . " " . $arr[1], ",");
                    }
                    return "";
                }
            }
            return $item->delivered_time;
        }

        return '';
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
     * @param $orderIds
     * @param $handleData
     * @return void
     * @deprecated
     */
    public function getHandleData($orderIds, &$handleData)
    {
        \App\Helper::deprecatedLog('OutboundOrder::getHandleData');
        // 批量去查询 delivery
        $deliveryBatch = OutboundOrderDelivery::query()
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

    public function chargeItemsMap()
    {
        return [
            static::TYPE_OUTBOUND_ORDER => new Services\Charge\Manager\OutboundOrderManager($this),
            static::TYPE_RETURN_ORDER => new Services\Charge\Manager\ReturnOrderClaimManager($this),
            static::TYPE_TRANSFER => new Services\Charge\Manager\BulkOrderTransferManager($this),
            static::TYPE_CUSTOMER_LABEL => new Services\Charge\Manager\BulkOrderCustomerLabelManager($this),
            static::TYPE_BILL_TO_THIRD => new Services\Charge\Manager\BulkOrderBillToThirdManager($this),
            static::TYPE_VC => new Services\Charge\Manager\BulkVCOrderManager($this),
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
        if ($this->isSmallOrder()) {
            return $this->shipping_channel_key;
        }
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
                    throw new LogicException("Warehouse entry has been used.");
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


    public function autoGetLable()
    {
        if (!$this->canGetLabel()) {
            return true;
        }

        $count = 0;
        foreach ($this->deliveries as $deliveryIndex => $delivery) {
            try {
                // 去掉渠道显性判断 UPS_GRD 3. 是否自动获取 label 是
                // 去掉渠道显性判断 FedEx_GRD 4. 是否自动获取 label 是
                // 去掉渠道显性判断 FedEx_GRD_LARGE 3. 是否自动获取 label 是
                /** @var ShippingChannel $shippingChannel */
                $shippingChannel = $delivery->getShippingChannel();
                if ($shippingChannel && $shippingChannel->isAutoGetLable() && !$delivery->isCustomChannel()) { /** @phpstan-ignore-line */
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


    public function validateLable()
    {
        if (!$this->canGetLabel()) {
            foreach ($this->deliveries as $deliveryIndex => $delivery) {
                foreach ($delivery->boxes as $box) {
                    if (strlen($box->label_image_url) < 1) {
                        throw new LogicException('请上传Tracking为 ' . $box->tracking_no . ' 的箱子的Label');
                    }
                }
            }
        }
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
        if (static::TYPE_VC === $this->order_type) {
            $errors = [];
            foreach ($this->deliveries as $index => $delivery) {
                if (strlen($delivery->packing_slip_url) < 1) {
                    $errors[] = '发货信息' . ($index + 1) . '未上传箱唛';
                }
            }
            if (!empty($errors)) {
                $msg = join('; ', $errors);
                throw new LogicException($msg);
            }
        }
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
                    OutboundOrderDeliveryBox::whereIn('id', array_column($updateBox, 'id'))->update(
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
        $delivery = new OutboundOrderDelivery($formData);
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
                $commodity = Commodity::query()
                    ->withoutDisabled()
                    ->where('id', $item['id'])
                    ->where('user_id', \auth()->id())
                    ->first();

                if (!$commodity) {
                    throw new LogicException('Box' . ($index + 1) . "产品" . $item['id'] . "不存在, 请检查");
                }

                $deliveryItem = new OutboundOrderDeliveryItem(
                    [
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]
                );
                $delivery->items()->save($deliveryItem);
            }

            // 发货信息分箱
            $newBox = new OutboundOrderDeliveryBox();
            $newBox->type = 'box';

            // 包材选项：
            if (isset($boxData['package_type']) && !OutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                throw new LogicException("不支持的包材选项" . $boxData['package_type']);
            } elseif (isset($boxData['package_type']) && OutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                $newBox->package_type = $boxData['package_type'];
            }

            $delivery->boxes()->save($newBox);

            // 发货信息分箱包含的货物
            foreach ($items as $item) {
                $boxItem = new OutboundOrderDeliveryBoxItem();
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
        $delivery = new OutboundOrderDelivery();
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
            $info = OutboundOrderDeliveryBox::query()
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
                $commodity = Commodity::query()
                    ->withoutDisabled()
                    ->where('id', $item['id'])
                    ->where('user_id', \auth()->id())
                    ->first();

                if (!$commodity) {
                    throw new LogicException('Box' . ($index + 1) . "产品" . $item['id'] . "不存在, 请检查");
                }

                $deliveryItem = new OutboundOrderDeliveryItem(
                    [
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]
                );
                $delivery->items()->save($deliveryItem);
            }

            // 发货信息分箱
            $newBox = new OutboundOrderDeliveryBox();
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
            if (isset($boxData['package_type']) && !OutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
                throw new LogicException("不支持的包材选项" . $boxData['package_type']);
            } elseif (isset($boxData['package_type']) && OutboundOrderDeliveryBox::isValidPackageTypes($boxData['package_type'])) {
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
                $boxItem = new OutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $item['id'];
                $boxItem->count = $item['count'];
                $newBox->items()->save($boxItem);
            }
        }
    }

    public function createOrderFromData($data, $isTransport = false)
    {
        if (in_array($this->order_type, static::typesForScan())) {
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
                    $box = InboundOrderBox::find($box['box_id']);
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
            $delivery = new OutboundOrderDelivery($formData);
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

                $deliveryItem = new OutboundOrderDeliveryItem(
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

                        $deliveryItem->newBarcodes()->save(new OutboundOrderDeliveryItemNewBarcode([
                            'new_barcode' => $newBarcode['new_barcode'],
                            'count' => $newBarcode['count'],
                        ]));
                    }
                }
            }

            if ($isTransport) {
                foreach ($boxes as $box) {
                    // 发货信息分箱
                    $newBox = new OutboundOrderDeliveryBox();
                    $newBox->type = 'box';
                    $delivery->boxes()->save($newBox);

                    // 发货信息分箱包含的货物
                    // boxes: [{"items": [{"commodity_id": 1, "count": 1}]}]
                    foreach ($box["items"] as $item) {
                        $boxItem = new OutboundOrderDeliveryBoxItem();
                        $boxItem->commodity_id = $item['commodity_id'];
                        $boxItem->count = $item['count'];
                        $newBox->items()->save($boxItem);
                    }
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
            $count += OutboundOrderDeliveryBox::where('delivery_id', $delivery->id)->count();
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
                        OutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                        OutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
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
                    OutboundOrderDeliveryTempItem::insert($rows);  // 建立临时分箱产品数据

                    $this->autoSubbox($packages, $deliveries, 'large');

                    foreach ($deliveries as $delivery) {
                        OutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->chunk(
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
                                OutboundOrderDeliveryBox::insert($deliverBoxes);
                                OutboundOrderDeliveryBoxItem::insert($itemsData);
                            }
                        );
                        OutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                        OutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
                    }
                }
            );
            if (in_array($this->order_type, BulkOutboundOrder::typesForScan())) {
                if ($this->boxes->count() > 0) {
                    throw new LogicException('该订单类型只能创建一个箱子。');
                }
            }
        } catch (Exception $exception) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $exception->getMessage());

            foreach ($deliveries as $delivery) {
                OutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                OutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
            }
        } catch (\Error $error) {
            Helper::WriteLog('sub_boxes_error', "orderId:" . $this->getOrderId() . ", Message:" . $error->getMessage());

            foreach ($deliveries as $delivery) {
                OutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();
                OutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();
            }
        }
    }

    public function autoSubbox($packages, $deliveries, $type)
    {
        foreach ($deliveries as $delivery) {
            $commodites = OutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)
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
        $commodites = OutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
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
                    OutboundOrderDeliveryTempBox::insert($boxes);
                    OutboundOrderDeliveryTempItem::where('id', $commodity['id'])
                        ->update(['count' => $commodity['count']]);
                    continue;
                }

                //查找是否有未分完的箱子 如果没有则新开一个箱子
                $box = OutboundOrderDeliveryTempBox::where('status', 0)->where('delivery_id', $deliveryId)->first();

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
                    OutboundOrderDeliveryTempBox::create($box);
                    //扣除已分箱的数量

                    OutboundOrderDeliveryTempItem::where('id', $commodity['id'])->update(['count' => $commodity['count'] - $count]);

                    break;
                } else {
                    if ($box->box_number > 0 && $sub_box_type == 1) {
                        $boxItem = Commodity::find($box->commodity_id);
                        $commodites = OutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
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

                                OutboundOrderDeliveryTempItem::where('id', $item['id'])->update(['count' => $item['count'] - $itemNumber]);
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
                            $bTempItem = OutboundOrderDeliveryTempItem::where('delivery_id', $deliveryId)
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
        $actualWeight = $params['weight'];

        // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
        // 因为出口易以客户传的重量扣费
        // 去掉渠道显性判断 ZIPTO_USPS 1. 是否取最大重量为扫描重量
        /** @var OutboundOrder $order */
        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $order->getShippingChannel();
        if ($shippingChannel) {
            /** @phpstan-ignore-line */
            $actualWeight = $shippingChannel->calcActualWeight($order, $actualWeight);
        }

        $actualLength =  $params['length'];
        $actualWidth  = $params['width'];
        $actualHeight = $params['height'];

        if (!is_numeric($actualLength) || !is_numeric($actualWidth) || !is_numeric($actualHeight)) {
            throw new LogicException('实际长宽高必须都为数字，请检查输入');
        }

        [$actualLength, $actualWidth, $actualHeight] = Helper::fixAllDimensions((float)$actualLength, (float)$actualWidth, (float)$actualHeight, 'scan-order', $order);
        //实际长宽高都填写的情况下进行校正
        if (!Helper::isDimensionsCorrect($actualLength, $actualWidth, $actualHeight)) {
            [$actualLength, $actualWidth, $actualHeight] = Helper::dimensionsCorrect($actualLength, $actualWidth, $actualHeight);
        }

        if ($actualWeight > pow(10, 8) || $actualHeight > pow(10, 8) || $actualWidth > pow(10, 8) || $actualLength > pow(10, 8)) {
            throw new LogicException('长宽高、重量的最大值为100,000,000. 请检查是否超出最大值.');
        }

        $order->validateOrderItems();
        $order->validateShippingChannel(true, [
            'width' => $actualWidth,
            'length' => $actualLength,
            'height' => $actualHeight,
            'weight' => $actualWeight,
        ]);

        \DB::transaction(function () use (&$order, $actualWeight, $actualLength, $actualWidth, $actualHeight) {

            $order->actual_weight = $actualWeight * 1000;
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
            $order->save();

            if ($order->state == OutboundOrder::STATE_WAITING_FOR_MEASUREMENT) {// 待测量状态才需要变换状态
                // 标记对应机器人作业已出库
                RobotOrderJobTask::orderOutbound($order->id, OutboundOrder::class);

                // 状态从 待测量 -> 未扣费 且 抛入扣费队列
                // 大宗出库单
                try {
                    $order->charge();
                } catch (ChargeException | UserStatementException | InventoryException | LogicException $e) {
                    if ($order->canRunEvent('deduce_failed')) {
                        $order->runEvent('deduce_failed');
                    }
                    throw new LogicException($e->getMessage() . '，订单已进入未扣费状态。');
                }
            }
        });

        return [
            'data' => $order
        ];
    }
}
