<?php

namespace App\Services\Business\OutboundOrder\Sorting\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\OrderItem;
use App\Services\Business\OutboundOrder\Sorting\Validator\CreateSortingBatchValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
use App\Warehouse;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Jobs\HybridPicking\HybridPickingCreateOrderJob;
use Throwable;

/**
 * 创建分拣批次
 */
class CreateSortingBatchService extends ServiceAbstract
{
    public array $rules = [
        CreateSortingBatchValidate::class,
    ];

    protected ?Lock $lock = null;

    protected function beforeHandle(): void
    {
        $ids = $this->data['ids'] ?? [];
        $lockKey = 'lock:batch_order_creating:' . md5(implode(',', $ids));
        $lock = Cache::lock($lockKey, 180);
        if (!$lock->get()) {
            throw new LogicException(Helper::trans('common.too-many-requests'));
        }
        $this->lock = $lock;
    }

    /**
     * @throws LogicException
     */
    protected function run(): OutboundOrderPickingBatch
    {
        $ids = $this->data['ids'];
        $sortWith = $this->data['sortWith'] ?? OutboundOrderPickingBatch::SORT_WITH_MANUAL;

        $ordersQuery = OutboundOrder::query()
            ->whereIn('id', $ids)
            ->with([
                'items.commodity',
                'items.stockTake',
                'shipTo',
                'shipOrderAddress',
                'packingMaterial',
                'warehouse',
                'user',
                'backlogs.container',
            ]);

        if ($sortWith === OutboundOrderPickingBatch::SORT_WITH_ROBOT) {
            $ordersQuery->whereNull('pick_failed_at');
        }

        if ($ordersQuery->count() == 0) {
            throw new LogicException(Helper::trans('batch-outbound-orders.store.no-valid-orders'));
        }

        /** @var Collection<int, OutboundOrder> $orders */
        $orders = $ordersQuery->get();

        // 查询本批次的订单，对应的储位层级
        $layer = [];
        foreach ($orders as $order) {
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            foreach ($order->backlogs as $backlog) {
                $layer[] = $backlog->container->layer;
            }
            // 每个订单都去重一次，防止超大订单量的批次内存溢出。
            $layer = array_values(array_unique($layer));
        }

        /** @var OutboundOrderPickingBatch $batch */
        $batch = null;
        DB::transaction(function () use ($orders, $sortWith, &$batch, $layer) {
            $batch = new OutboundOrderPickingBatch();
            $batch->sort_with = $sortWith;
            $batch->layer = $layer;
            $batch->save();

            /** @psalm-suppress InvalidArgument */
            $batch->orders()->saveMany($orders);

            $warehouseId = null;
            $areaRack = 0;
            $areaStack = 0;

            foreach ($orders as $order) {
                if ($order->isTransfer()) {
                    throw new LogicException(Helper::trans('batch-outbound-orders.store.transfer-not-allowed', ['order_id' => $order->orderId]));
                }
                if (!$order->isState(OutboundOrder::STATE_WAITING_FOR_SORT)) {
                    throw new LogicException(Helper::trans('batch-outbound-orders.store.invalid-state', ['order_id' => $order->orderId]));
                }
                // 校验：如果订单有 label ，但是未打水印，不能创建批次
                if ($order->label_image_url && !$order->isWatermarked()) {
                    $order->labelImageWatermarkByKafka();
                    // 有库存但是没有打水印，属于异常情况，需要飞书通知，排查原因
                    // @codingStandardsIgnoreLine
                    Feishu::sendNotifyText('订单 ' . $order->orderId . ' 库存充足但是没有打水印，不能创建批次，请排查原因', Feishu::LEVEL_WARN, [Feishu::TAG_WATERMARK]);
                    throw new LogicException(Helper::trans('batch-outbound-orders.store.label-watermarking', ['order_id' => $order->orderId]));
                }

                // 校验是否库存充足
                $order->getSortDetail();
                foreach ($order->items as $item) {
                    // 判断每个 sku 是否都库存充足，如果不充足，不能创建
                    if ($item->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                        throw new LogicException(Helper::trans('batch-outbound-orders.store.insufficient-stock', ['order_id' => $order->orderId, 'sku' => $item->commodity->SKU]));
                    }

                    // 统计发货区域
                    $storageArea = $item['area'];
                    if (Warehouse::AREA_RACK == $storageArea) {
                        $areaRack++;
                    } elseif (Warehouse::AREA_STACK == $storageArea) {
                        $areaStack++;
                    }

                    // 拣货类型为机器人时，判断储位 id 是否在允许的范围之内
                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT == $sortWith) {
                        RobotOrderJob::checkStorageAvailable($order, $item->commodity_id, $storageArea);
                    }
                }

                // 删除掉多余属性
                unset($order->items);
                unset($order->sufficiency);

                if (is_null($warehouseId)) {
                    $warehouseId = $order->warehouse_id;
                }
                if ($warehouseId !== $order->warehouse->id) {
                    throw new LogicException(Helper::trans('batch-outbound-orders.store.different-warehouse', ['warehouse1' => $warehouseId, 'warehouse2' => $order->warehouse->id]));
                }
                $order->runEvent('sort');
            }

            // 流通区拣货
            if (0 != $areaRack && 0 == $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_RACK;
                // 密集区拣货
            } elseif (0 == $areaRack && 0 != $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_STACK;
                // 混合拣货
            } elseif (0 != $areaRack && 0 != $areaStack) {
                $batch->sort_area = OutboundOrderPickingBatch::SORT_AREA_MIX;
            }

            $batch->warehouse_id = $warehouseId;
            $batch->save();

            /** @psalm-suppress InvalidArgument */
            $this->verifyShippingChannelExclusivity($orders);
        });

        return $batch;
    }

    protected function afterHandle($result): void
    {
        /** @var OutboundOrderPickingBatch $batch */
        $batch = $result;
        if (OutboundOrderPickingBatch::SORT_WITH_HYBRID == $batch->sort_with) {
            $adminId = $this->data['admin_id'] ?? null;
            // 给该批次上锁，状态更新完成以后解锁
            Cache::put('batch_create_hybrid_job_' . $batch->id, 1);

            HybridPickingCreateOrderJob::dispatch([
                'admin_id' => $adminId,
                'outbound_order_picking_batch_id' => $batch->id,
            ]);
        }

        $this->releaseLock();
    }

    protected function onFailed(Throwable $e): void
    {
        $this->releaseLock();
    }

    private function releaseLock(): void
    {
        if ($this->lock) {
            $this->lock->release();
            $this->lock = null;
        }
    }

    /**
     * 检查创建小包分拣批次时是否有独占渠道
     * @throws LogicException
     */
    private function verifyShippingChannelExclusivity(Collection $orders): void
    {
        // 去掉渠道显性判断 PAC_SS 6. 统计不能和其他渠道一起分拣的订单数量
        // 去掉渠道显性判断 ZIPTO_HD_LTL 5. 统计不能和其它渠道一起分拣的订单数量
        $exclusivityCount = 0;
        $exclusivityChannel = [];
        $orderShippingChannelKeys = $orders->map(function ($order) use (&$exclusivityCount, &$exclusivityChannel) {
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $order->getShippingChannel();
            if ($shippingChannel && !$shippingChannel->canSortWithOtherChannel()) { /** @phpstan-ignore-line */
                $exclusivityChannel[] = $order->shipping_channel_key;
                $exclusivityCount++;
            }
            return $order->shipping_channel_key;
        });

        // 如果存在多个渠道
        if ($orderShippingChannelKeys->unique()->count() > 1) {
            // #1979  PAC_SS 自定义渠道不能和非自定义渠道订单一起分拣
            // #1979 ZIPTO_HD_LTL 不能和其它渠道订单一起分拣
            if ($exclusivityCount > 0) {
                $exclusivityChannelStr = implode(',', array_unique($exclusivityChannel));
                throw new LogicException(Helper::trans('batch-outbound-orders.store.exclusive-channel', ['channels' => $exclusivityChannelStr]));
            }
        }
    }
}
