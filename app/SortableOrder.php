<?php

namespace App;

use App\Exceptions\LogicException;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Database\Eloquent\Collection;

/**
 * 分拣类，在此类中处理分拣逻辑，尽可能屏蔽大宗和小包的差异
 * 24年6月： 因为大宗将扩展储位3.0的功能，此类功能扩展为：锁定库存相关逻辑。
 * 后续可以可以考虑修改一个类名，SortableOrder 不足体现其功能
 *
 * 大宗和小包订单继承自此类
 * @property int|string $warehouse_id
 * @property bool|null $stock_sufficiency
 * @property Collection|null $items
 * @property int $user_id
 * @property string|null $orderId
 * @property int|null $batch_id
 * @method Collection|mixed items()
 * @property string $state
 * @property string $sort_area
 * @property array|null $meta
 */
class SortableOrder extends AppModel
{
    //订单状态
    const STATE_CONFIRMING = 'confirming'; //确认中，用于打印水印。 打印成功，则进入下一状态，否则还原为上一状态
    const STATE_ACCOUNTING_INVENTORY = 'accounting_inventory';
    const STATE_WAITING_FOR_SORT = 'waiting_for_sort';
    const STATE_SORTING = 'sorting';
    const STATE_SORTED = 'sorted';


    /**
     * 判断是否大宗订单
     * @return bool
     */
    private function isBulkOrder()
    {
        return get_class($this) == BulkOutboundOrder::class;
    }

    /**
     * 判断是否小包订单
     * @return bool
     */
    private function isOrder()
    {
        return get_class($this) == OutboundOrder::class;
    }

    /**
     * 获取订单model
     */
    public function getOrder($orderId)
    {
        if ($this->isBulkOrder()) {
            return BulkOutboundOrder::find($orderId);
        }
        return OutboundOrder::find($orderId);
    }

    /**
     * @param $commodity_id
     * @param $warehouse_id
     * 判断某个商品库存是否充足
     * return bool
     */
    public function getAvaiableCount($commodity_id, $warehouse_id)
    {

        if ($this->isOrder()) {
            $commodity = Commodity::withTrashed()->where('id', $commodity_id)->first();
            $totalCount = $commodity->totalCountByWarehouse($warehouse_id);
            $availableCount = $totalCount - $commodity->sortingCountByWarehouse($warehouse_id);
            return $availableCount;
        } else {
            $bulkCommodity = BulkCommodity::find($commodity_id);
            $availableCount = $bulkCommodity->availableCount($warehouse_id);
            return $availableCount;
        }
    }


    /**
     * @param $forceRecount
     * 判断库存是否充足
     * @return array|false
     */
    public function tryLockStockSufficiency($forceRecount = false)
    {
        //进入等待分拣状态的订单，如果成功锁到库存（确认时当前实际库存-sorting_count>=当前订单需要的库存数）则标记有货，否则标记缺货；
        //如果一个订单包含多个SKU，如SKU1有10个，SKU2有5个；
        //假设SKU1剩余可用库存数为10个，而SKU2剩余可用库存数不足5个，则该订单一个库存都锁不了；

        // 订单有可能已经被其他进程锁库了，这里应当读取最新状态
        // 如果已经被锁定，则此时不应该再锁定
        $this->refresh();
        if (true === $this->stock_sufficiency && !$forceRecount) {
            Helper::writeLog('inventory', "订单 {$this->orderId} 已经锁定库存，无需重复锁定");
            return false;
        }
        $orderItems = $this->items()->get();
        if (!$orderItems || $orderItems->count() < 1) {
            Helper::writeLog('inventory', "订单 {$this->orderId} 不含商品，无需锁定库存");
            return false;
        }

        Helper::WriteLog('inventory', "order_items:" . json_encode($orderItems));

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
            if ($this->isOrder()) {
                // 判断是否库存足够
                $commodity = Commodity::find($_cId);
                if (!$commodity->canDeduceCount($_needCount, $this->warehouse_id, false)) {
                    Helper::WriteLog('inventory', "小包订单 {$this->orderId} 商品 {$_cId} 可用库存不足，锁库失败");
                    $canLockSufficiency = false;
                    break;
                }
            }

            $availableCount = $this->getAvaiableCount($_cId, $this->warehouse_id);
            Helper::WriteLog('inventory', "orderId:{$this->orderId}  availableCount:" . $availableCount . 'needCount:' . $_needCount . 'commodity_id:' . $_cId . 'warehouse_id:' . $this->warehouse_id);
            if ($availableCount < $_needCount) {
                Helper::WriteLog('inventory', "订单 {$this->orderId} 商品 {$_cId} 可用库存不足, 锁库失败");
                $canLockSufficiency = false;
                break;
            }
            $lockedResult[$_cId] = [
                'leftAvailableCount' => $availableCount - $_needCount,
            ];
            Helper::writeLog('inventory', "订单 {$this->orderId} 商品 {$_cId} 库存充足，锁库后剩余可用库存 {$lockedResult[$_cId]['leftAvailableCount']}");
        }
        \DB::transaction(function () use ($orderItems, $canLockSufficiency) {
            if ($canLockSufficiency) {
                foreach ($orderItems as $item) {
                    $item->commodity->addSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                }
                $this->stock_sufficiency = true;
            } else {
                $this->stock_sufficiency = false; //缺货也必须要记录
            }
            $this->save();
        });

        if (true === $this->stock_sufficiency) {
            Helper::WriteLog('inventory', "{$this->orderId}, 锁库存成功");
            Helper::WriteLog('inventory', $lockedResult);
            return $lockedResult;
        }
        Helper::WriteLog('inventory', "{$this->orderId} 锁库存失败");
        return [];
    }


    /**
     * @return void
     * 解除锁定
     */
    public function freeStockSufficiency()
    {
        \DB::transaction(function () {
            if (true === $this->stock_sufficiency) {
                $this->items->each(function ($item) {
                    $item->commodity->deduceSortingCount(
                        $item->count,
                        $this->warehouse_id
                    );
                    $type = $this->isBulkOrder() ? BulkOutboundOrder::class : OutboundOrder::class;
                    BusinessEventsInventory::availableIncreaseEvent($this->user_id, $this->warehouse_id, $item->commodity_id, $type, 5);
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
        if (is_null($r)) {
            return null;
        }
        return $r;
    }


    /**
     * 库存核算中的订单，变更为确认状态
     */
    public function fireConfirmedEvent()
    {
        $queue = 'inventory_';
        $i = (int)substr($this->user_id, -1);
        if ($i == 0 || ($i % 2) === 0) {
            $queue .= '2';
        } else {
            $queue .= '1';
        }
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:' . $queue);

        $order = $this->getOrder($this->id);
        Helper::writeLog('inventory', 'CheckingOrderInventoryJob queue:' . json_encode($order->toArray()));


        CheckingOrderInventoryJob::dispatch($order)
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

    //取消分拣
    public function cancelSort()
    {
        if ($this->isBulkOrder()) {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_BULK_ORDER_CHANGE_STATE);
        } else {
            SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        }

        $this->batch_id = null;
    }


    // 完成分拣
    public function finishSort()
    {
    }


    // 取消确认
    public function cancelConfirm()
    {
        SimpleRoughLock::banByLock(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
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
                    $query = $this->isBulkOrder() ? BulkWarehouseStorage::query()->whereIn('type', [
                        BulkWarehouseStorage::TYPE_BOX,
                        BulkWarehouseStorage::TYPE_TRUCK,
                        null,
                    ]) : WarehousesStorage::query();
                    $container = $query->where([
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
                            $this->isBulkOrder() ? WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER :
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
                        $this->isBulkOrder() ? WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER :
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
     * Label 图片打水印
     * @return bool
     */
    public function labelImageWatermarkByKafka($scene = '')
    {
        // 如果是大宗订单，只有第三方订单需要打水印
        if ($this->isBulkOrder() && !in_array($this->type, [
                BulkOutboundOrder::TYPE_CUSTOMER_LABEL,
                BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            ])) {
            return false;
        }
        $order = $this->isBulkOrder() ? $this->boxes->first() : $this;
        $labelImageUrl = $order->attributes['label_image_url'];
        $originUrl = Helper::ossUrl($labelImageUrl);
        if ($originUrl == '') {
            if ($this->isBulkOrder()) {
                throw new LogicException("确认失败，订单未发现label");
            } else if ($this->isShippingLabelRequired()) {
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
        if (!str_contains($originUrl, $this->orderId) && isset($order->meta['origin_label'])) {
            $originUrl = Helper::ossUrl($order->meta['origin_label']);
        } else {
            // 如果第一次打印，保存 label 原始图片到 meta
            $data = ['origin_label' => $labelImageUrl];
            $order->meta = $order->meta ? array_merge($order->meta, $data) : $data;
            $order->save();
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

        if ($this->isBulkOrder()) {
            $channel = $this->deliveries->first()->getShippingChannel();
            $boxAdapterOrder = new BulkOutboundOrderDeliveryBoxShippingAdapter($order, $channel);
            $shippingChannel = $boxAdapterOrder->getShippingChannel();
        } else {
            $shippingChannel = $this->getShippingChannel();
        }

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
}
