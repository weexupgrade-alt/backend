<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\HybridPickingOrderJobTask;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\RobotOrderJobTask;
use App\Observers\UserDisableObserver;
use App\Scopes\BulkOrderTypeScope;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\Charge\IChargeable;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BulkOutboundOrder
 *
 * @property int $id
 * @property string|null $shipping_channel_key
 * @property string $orderId
 * @property string|null $ref_no
 * @property string $state
 * @property string $type
 * @property int $user_id
 * @property array|null $meta
 * @property array|null $price_table
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property bool $is_mws
 * @property int $auto_label
 * @property array|null $state_table
 * @property array|null $addtion_price_table
 * @property int $warehouse_id
 * @property string|null $remark
 * @property string|null $sales_name
 * @property string|null $sales_order_id
 * @property string|null $sales_order_meta
 * @property mixed|null $charged_meta
 * @property mixed|null $commodity_id_with_counts.
 * @property string|null $charged_error
 * @property string|null $charged_failed_at
 * @property string|null $erp_name
 * @property string|null $erp_order_id
 * @property bool $is_transport
 * @property array|null $transport_meta
 * @property string|null $bill_third_party_account
 * @property string|null $bill_third_party_postal_code
 * @property string|null $scan_order_at
 * @property string|null $source 订单来源
 * @property string|null $type_backup 旧type备份,以后删除
 * @property string $currency
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrderDeliveryBox[] $boxes
 * @property-read int|null $boxes_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $order_price_table
 * @property-read mixed $show_state
 * @property mixed $scan_type_but_ignore
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 * @property-read \App\User|null $user
 * @property string|null $tracking_no
 * @property string|null $package_type
 * @property string|null $weight
 * @property int|null $batch_id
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
 * @property string|null $dhl_packing_id
 * @property string|null $dhl_packing_request_id
 * @property bool|null $dhl_packing_is_closeout
 * @property string|null $cn22_form_url
 * @property string|null $shop_name
 * @property string|null $order_type
 * @property int|null $entry_id
 * @property string|null $sku_info
 * @property string $dimension_unit
 * @property bool $is_package
 * @property int $package_id
 * @property string|null $delivery_info
 * @property string|null $delivered_time
 * @property string|null $arrived_shipping_time
 * @property bool $is_imported
 * @property bool $osm_packing_is_closeout
 * @property array|null $shipping_channel_meta
 * @property string|null $shopify_order_id shopify order id
 * @property string|null $confirm_at
 * @property bool|null $stock_sufficiency true=有货；false=缺货；null=订单处于未确认\已结束\已删除等状态
 * @property int $item_count 商品数量
 * @property string|null $sort_area 拣货区域：流通区/rack,密集区/stack,混合/mix
 * @property mixed $dimension_info 尺寸信息
 * @property \Illuminate\Support\Carbon|\Carbon\Carbon|null $robot_pick_failed_at 机器人拣货失败时间
 * @property string|null $shipment_id
 * @property string|null $last_printed_at 最后一次打印时间
 * @property bool $is_robot_pickable 是否支持机器人拣货
 * @property string|null $warehouse_code 仓库编码，批量中转有填写
 * @property string|null $reference_1 参考信息1
 * @property string|null $reference_2 参考信息2
 * @property string|null $third_part_order_id 第三方订单id，批量创建订单时会填写
 * @property string|null $packing_slip_url 箱唛文件
 * @property string|null $bill_of_landing 提货单
 * @property int|null $sub_box_type 分箱类型
 * @property array|null $ship_from 三方直连的发货人信息
 * @property int $custom_channel 是否自提 0=不是  1=是
 * @property-read mixed $fule_rate
 * @property-read mixed $has_volume_weight
 * @property-read mixed $height
 * @property-read mixed $length
 * @property-read mixed $prices_table
 * @property-read mixed $raw_label_image_url
 * @property-read mixed $sort_image_url
 * @property-read mixed $sort_image_urls
 * @property-read mixed $sort_index
 * @property-read mixed $total_volume
 * @property-read mixed $width
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $hasManyItems
 * @property-read int|null $has_many_items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OrderItem[] $items
 * @property-read \App\OrderAddress|null $shipTo
 * @property-read \App\Models\Temu\TemuQueryBatchOrderList|null $temuBatchOrder
 * @property-read \App\Models\Temu\TemuQueryBulkBatchOrderList|null $temuBulkBatchOrder
 * @property-read \App\Warehouse|null $warehouse
 */
class BulkOutboundOrder extends OutboundOrder implements Auditable, IChargeable
{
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
                'before' => function () {
                },
                'after' => function () {
                }
            ],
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
                    $this->deleteBanLock(); // 删除并发锁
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
                    $this->deleteBanLock();// 删除并发锁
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
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING],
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
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING],
                'to' => static::STATE_WAITING_FOR_SUB_BOX,
                'before' => function () {
                },
                'after' => function () {
                    $this->performWarehouseHandleItems();
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'waiting_for_packing_slip_confirm',
                'from' => [static::STATE_DRAFT, static::STATE_CONFIRMING],
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'before' => function () {
                },
                'after' => function () {
                    $this->performWarehouseHandleItems();
                    $this->deleteBanLock(); // 删除并发锁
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
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'sub_box',
                'from' => static::STATE_WAITING_FOR_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'before' => function () {
                    // 检查订单是否缺货，「如果 item 库存不足，那订单肯定库存不足，所以不需要再对订单的 isStockSufficiency 进行判断」 暂时注释掉 @wanger 2025-05-24
                    // if (true !== $this->isStockSufficiency()) {
                    //     // 订单锁库失败
                    //     throw new LogicException('库存不足，订单锁定库存失败');
                    // }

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
                    $this->deleteBanLock(); // 删除并发锁
                }
            ],
            [
                'name' => 'confirm_sub_box',
                'from' => static::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                'to' => static::STATE_WAITING_FOR_PACKING_SLIP,
                'before' => function () {
                    // 检查订单是否缺货，「如果 item 库存不足，那订单肯定库存不足，所以不需要再对订单的 isStockSufficiency 进行判断」 暂时注释掉 @wanger 2025-05-24
                    // if (true !== $this->isStockSufficiency()) {
                    //     // 订单锁库失败
                    //     throw new LogicException('库存不足，订单锁定库存失败');
                    // }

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
                // 几何设备扫码出库 扫描完成进入 带测量阶段
                'name' => 'scan_finish',
                'from' => static::STATE_SORTED,
                'to' => static::STATE_WAITING_FOR_MEASUREMENT,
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
                    $this->checkRevert();
                },
            ],
            [
                'name' => 'deduce_failed',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_SORTED, static::STATE_WAITING_FOR_MEASUREMENT],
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

                    // 标记关联的混合拣货任务已出库
                    $this->markHybridPickingOrderJobTasks();
                }
            ],
            [
                'name' => 'run_charge',
                'from' => [static::STATE_WAITING_FOR_SHIP, static::STATE_SORTED, static::STATE_UNCHARGED, static::STATE_WAITING_FOR_MEASUREMENT],
                'to' => static::STATE_CHARGING,
                'before' => function () {
                    $lock = Cache::lock($this->orderId . "_charging", 10);
                    if (!$lock->get()) {
                        throw new LogicException("订单{$this->orderId}正在被其他进程扣费，请10秒后再查看订单最新状态");
                    }
                }
            ],
            [
                'name' => 'revert_charge',
                'from' => [static::STATE_CHARGING],
                'to' => static::STATE_UNCHARGED,
            ],
        ];

        $this->createMachine($states, static::STATE_DRAFT, $events);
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

        if ($this->state == static::STATE_WAITING_FOR_SORT && !$this->isPlatformOrder()) {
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

        if ($this->canDelete() && !$this->isPlatformOrder()) {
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
            //「waiting_for_packing_slip_confirm」这个状态机 直接转换状态 会到下一个订单状态所以直接可以删除并发锁
            $this->runEvent('waiting_for_packing_slip_confirm');
        } else {// 批量中转&&非转运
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
        if ($this->order_type == self::TYPE_TRANSFER) { //防御编程
            Feishu::sendNotifyText("订单{$this->orderId} 尝试打水印，不符合预期", Feishu::LEVEL_WARN);
            return;
        }

        $dataId = $this->id;
        $orderId = $this->orderId;
        \App\Helper::writeLog("kafka_bulk_box_add_watermark", "dataid : {$dataId} , order id : {$orderId} start");

        $boxLabels = [];

        $text = [];
        foreach ($this->hasManyItems as $item) {
            $text[] = $item->commodity->barCode . " * " . $item->count;
            $text[] = $item->commodity->SKU . " * " . $item->count;
            $text[] = $item->getLabelContainers();
        }
        $watermarkText = trim(implode("\n", $text), "\n");

        $pdfUrl = $this->getOriginLabelForMark();
        $boxLabels[] = ['pdf' => $pdfUrl, 'watermarkText' => $watermarkText];

        foreach ($boxLabels as $label) {
            list($pdfUrl, $watermarkText) = array_values($label);

            $taskHash = hash('sha256', $pdfUrl);

            //生产消息提交给Kafka
            $message = array();
            $message['taskHash'] = $taskHash;
            $message['taskType'] = 'OutboundOrderLabelWatermark';
            $message['apiType'] = 'pdf-watermark';
            $message['ids'] = $dataId;
            $message['orderId'] = $orderId;
            $message['backendTaskId'] = $this->backendTaskId;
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

            OutboundOrderLabelWatermark::dispatch($message);
            OutboundOrderLabelWatermarkTimeout::dispatch($message);
            \App\Helper::writeLog(
                "kafka_bulk_box_add_watermark",
                "orderId : {$orderId} , pdfUrl : {$pdfUrl} , watermarkText : {$watermarkText} dipatched"
            );
        }
    }


    public function markBarcodesToPDF()
    {
        $this->markBarcodesToPDFByKafka();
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
     * 标记关联的混合拣货任务为已完成
     */
    public function markHybridPickingOrderJobTasks()
    {
        HybridPickingOrderJobTask::orderComplete($this->id, self::class);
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

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can("admin.outbound-orders.full-access", $currentWarehouse);
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        static::addGlobalScope(new BulkOrderTypeScope());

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

                // whj-note: 因为 voidShipping 函数没有实质的逻辑，所以这里注释掉，后面经确认可以删掉代码
                //                $channel = $model->getShippingChannel();
                //                foreach ($model->boxes as $box) {
                //                    if ($box->meta['ups_label'] ?? false) {
                //                        $adapter = new BulkOutboundOrderDeliveryBoxShippingAdapter($box, $channel);
                //                        $api = $channel->getApiClassInstance($adapter);
                //                        $api->voidShipping();
                //                    }
                //                }

                SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_BULK_ORDER_CHANGE_STATE);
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


    public function calculateTotalVolume()
    {
        $volume = 0;

        if ($this->isNotTransfer()) { //非批量中转订单
            foreach ($this->hasManyItems as $item) {
                $volume += $item->commodity->width * $item->commodity->height * $item->commodity->length * $item->count;
            }
        } else {
            foreach ($this->boxes as $box) {
                $volume += $box->calculateTotalVolume();
            }
        }

        return $volume;
    }

    public function chargeItems()
    {
        // 在 ChargeManager 中，自提通过 custom_channel 字段判断
        return $this->getChargeManager()->chargeItemsSelected();
    }
}
