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
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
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
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use App\Traits\HasPriceTable;
use App\Traits\HasStateTable;
use App\Traits\ImagesToPdf;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Route;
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

    public static function tryResetOrderModel(Builder $query, $id)
    {
        $row = \DB::table('outbound_orders')->where('id', $id)->first();

        if ($row && $row->order_type == 'direct_order') {
            $query->setModel((new DirectOrder()));
        }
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
            static::STATE_WAITING_FOR_SUB_BOX,
            static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            static::STATE_WAITING_FOR_PACKING_SLIP,
            static::STATE_WAITING_FOR_TRACKING,
            static::STATE_WAITING_FOR_SHIP,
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

    public static function supportOrderTypes()
    {
        return [
            static::TYPE_OUTBOUND_ORDER,
            static::TYPE_DIRECT_ORDER,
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
        $this->morphMany(OrderLogistics::class, 'order');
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
        return $this->hasManyThrough(BulkOutboundOrderDeliveryItem::class, BulkOutboundOrderDelivery::class, 'order_id', 'delivery_id');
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
        return $this->items->sum('count');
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

        if ($this->isBulkOrder()) {
            $actions = array_merge($actions, ['edit-mark']);
        }

        if ($this->state == static::STATE_DRAFT) {
            if ($backendTaskMark['action'] !== 'confirm') {
                $actions = array_merge($actions, ['edit', 'confirm']);
            }
        } elseif ($this->isUserConfirmedState() || in_array($this->state, [static::STATE_SORTED, static::STATE_UNCHARGED])) {
            if ($channel && !$channel->isUSPS() && $this->state == static::STATE_WAITING_FOR_SORT) {
                $actions[] = 'cancel-confirm';
            }
        }

        if ($this->canDelete()) {
            $actions[] = 'delete';
        }

        if ($this->isSmallOrder() && $this->isUserDefinedChannelOrder()) {
            $actions[] = 'edit-tracking'; // 补充物流信息
        }

        if ($this->order_type == static::TYPE_DIRECT_ORDER) {
            $actions[] = 'print';
        }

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
        $actions = [];
        $backendTaskMark = $this->getBackendTaskMark();

        if ($this->adminCanDelete() && $backendTaskMark['action'] !== 'delete') {
            $actions = array_merge($actions, ['view', 'delete']);
        } else {
            $actions[] = 'view';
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

//        static::addGlobalScope(new OutboundOrderTypeScope());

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
        $array = parent::toArray();
        // @whj-notice items 属性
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

    public function getDeliveredTime($item)
    {
        if ($item->delivered_time) {
            $shippingChannel = \App\ShippingChannel::getFromPool(
                $item->shipping_channel_key,
                $item->user_id,
                $item->warehouse_id,
                true
            );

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
     * 是否小包订单
     */
    public function isSmallOrder()
    {
        return $this->order_type == static::TYPE_OUTBOUND_ORDER;
    }

    public function isBulkOrder()
    {
        return !$this->isSmallOrder();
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
            UserPanelService::NAME_PICKUP_SELF,
            UserPanelService::TYPE_COMMON_COMMODITY,
            UserPanelService::MODE_DEFAULT
        );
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
}

