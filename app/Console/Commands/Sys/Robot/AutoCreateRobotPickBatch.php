<?php

namespace App\Console\Commands\Sys\Robot;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Helper;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Scopes\BulkOrderTypeScope;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Barryvdh\Reflection\DocBlock\Type\Collection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// @codingStandardsIgnoreStart
class AutoCreateRobotPickBatch extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'robot:robot-auto-create-pick-batch';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '自动创建机器人拣货批次';

    // 忽略的物流渠道 https://github.com/zipto/backend-app/issues/3234#issuecomment-2444362511
    private $ignoreShippingChannelKeys = ['PAC_SS', 'ZIPTO_HD_LTL'];

    private $ordersLimit = 100;


    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        $warehouseId = 1; // 只有 IL1 启用机器人
        Helper::writeLog('robot-auto-create-pick-batch', '开始执行自动创建机器人拣货批次脚本');

        // 按订单类型创建机器人拣货批次
        $orderTypes = [
            'outbound_order',
            'customer_label',
            'bill_to_third',
        ];

        foreach ($orderTypes as $orderType) {
            Helper::writeLog('robot-auto-create-pick-batch', '开始执行自动创建机器人拣货批次脚本 - ' . $orderType);
            $batchOutboundOrders = [];

            if (in_array($orderType, [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD])) {
                $query = BulkOutboundOrder::query()
                    ->withoutGlobalScope(BulkOrderTypeScope::class)
                    ->where('order_type', $orderType);

                $batchAbleType = BulkOutboundOrder::class;
            } else {
                // 去掉渠道显性判断 PAC_SS 5. 是否支持自动创建机器人拣货批次「否」 脚本参数，不做处理
                // 去掉渠道显性判断 ZIPTO_HD_LTL 4. 是否支持自动创建机器人拣货批次「否」脚本参数，不做处理
                $query = OutboundOrder::query()
                    ->whereNotIn('shipping_channel_key', $this->ignoreShippingChannelKeys)
                    ->where('order_type', $orderType);

                $batchAbleType = OutboundOrder::class;
            }

            $query->where('warehouse_id', $warehouseId)
                ->where('state', OutboundOrder::STATE_WAITING_FOR_SORT)
                ->where('is_robot_pickable', true)
                ->orderBy('created_at', 'asc')
                ->with(['backlogs.container'])
                ->chunkById($this->ordersLimit, function ($orders) use ($warehouseId, &$batchOutboundOrders, $batchAbleType, $orderType) {
                    Helper::writeLog('robot-auto-create-pick-batch', '自动创建机器人批次');
                    Helper::writeLog('robot-auto-create-pick-batch', '订单总数：' . $orders->count());

                    try {
                        \DB::transaction(function () use ($orders, $warehouseId, &$batchOutboundOrders, $batchAbleType, $orderType) {
                            $areaRack = 0;
                            $areaStack = 0;
                            $availableOrders = new Collection();
                            $layer = [];
                            foreach ($orders as $order) {
                                Helper::writeLog('robot-auto-create-pick-batch', '开始处理订单：' . $order->orderId . '，状态：' . $order->state . '， 渠道：' . $order->shipping_channel_key . ', 机器人可拣货：' . $order->is_robot_pickable);

                                // 一件代发
                                if ($orderType == OutboundOrder::TYPE_OUTBOUND_ORDER) {
                                    // 校验：如果订单有 label ，但是未打水印，不能创建批次
                                    // 如果未打过水印，那么 label 地址是类似: /label-of-images/2023/10/label-image-of-3197-O800002310100005
                                    // 如果打过了水印，label 地址是类似：/label-of-pdfs/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf
                                    if ($order->getAttribute('label_image_url') && strpos($order->getAttribute('label_image_url'), $order->orderId) !== false) {
                                        $order->labelImageWatermarkByKafka();
                                        Helper::writeLog('robot-auto-create-pick-batch', '订单：' . $order->orderId . ' 正在打水印，无法创建批次');
                                        continue;
                                    }

                                    foreach ($order->items as $item) {
                                        // 判断每个 sku 是否都库存充足，如果不充足，不能创建
                                        if ($item->lock_status != OrderItem::SKU_SUFFINCIENCY) {
                                            Helper::writeLog('robot-auto-create-pick-batch', '订单：' . $order->orderId . '，SKU：' . $item->commodity->SKU . ' 库存不足,无法创建批次');
                                            continue;
                                        }

                                        // 统计发货区域
                                        /** @psalm-suppress RedundantCondition
                                         *  @psalm-suppress TypeDoesNotContainNull
                                        */
                                        $storageArea = Commodity::getOutboundAreaStatic($item->commodity_id, $warehouseId ?? $order->warehouse->id); /** @phpstan-ignore-line */
                                        if (Warehouse::AREA_RACK == $storageArea) {
                                            $areaRack++;
                                        } elseif (Warehouse::AREA_STACK == $storageArea) {
                                            $areaStack++;
                                        }
                                    }
                                } else {
                                    // 平台自提
                                    $commodityIds = $order->items->pluck('commodity_id')->unique();
                                    foreach ($commodityIds as $commodityId) {
                                        // 统计发货区域
                                        $storageArea = Commodity::getOutboundAreaStatic($commodityId, $warehouseId);
                                        if (Warehouse::AREA_RACK == $storageArea) {
                                            $areaRack++;
                                        } elseif (Warehouse::AREA_STACK == $storageArea) {
                                            $areaStack++;
                                        }
                                    }
                                }

                                // 校验：如果订单状态不是等待拣货，则跳过
                                try {
                                    if ($order->refresh()->state != OutboundOrder::STATE_WAITING_FOR_SORT) {
                                        throw new \Exception("订单状态不是等待拣货");
                                    }
                                    $order->runEvent('sort');
                                } catch (\Exception $e) {
                                    Helper::writeLog('robot-auto-create-pick-batch', '订单：' . $order->orderId . '，状态更新失败, Exception：' . $e->getMessage());
                                    continue;
                                }
                                Helper::writeLog('robot-auto-create-pick-batch', '订单：' . $order->orderId . '，状态更新成功');
                                $order->backlogs->each(function ($log) use (&$layer) {
                                    $layer[] = $log->container->layer;
                                });
                                $layer = array_values(array_unique($layer));
                                $availableOrders[] = $order;
                            }
                            // 如果有订单，则创建机器人拣货批次
                            if (count($availableOrders) > 0) {
                                // 创建机器人拣货批次
                                $batch = new OutboundOrderPickingBatch();
                                $batch->batchable_type = $batchAbleType;
                                $batch->bulk_print_state = null;
                                $batch->layer = $layer;
                                $batch->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;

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
                                $batch->orders()->saveMany($availableOrders);

                                $batchOutboundOrders[] = $batch;
                                Helper::writeLog('robot-auto-create-pick-batch', 'batchable_type：' . $batch->batchable_type);
                                Helper::writeLog('robot-auto-create-pick-batch', '机器人批次 ' . $batch->id . ' 创建成功');
                            }
                        });
                    } catch (\Exception $e) {
                        Feishu::sendNotifyText('自动创建机器批次失败，请检查错误日志：robot-auto-create-pick-batch', Feishu::LEVEL_ERROR, [
                            Feishu::TAG_ROBOT
                        ]);
                        Helper::writeLog('robot-auto-create-pick-batch', '自动创建机器批次失败，数据库事务回滚，Exception：' . $e->getMessage());
                    }
                });


            Helper::writeLog('robot-auto-create-pick-batch', '已完成机器人批次创建 - ' . $orderType . '，总数：' . count($batchOutboundOrders));

            foreach ($batchOutboundOrders as $batchOutboundOrder) {
                Helper::writeLog('robot-auto-create-pick-batch', '自动确认机器人批次：' . $batchOutboundOrder->id);
                try {
                    // 给该批次上锁，状态更新完成以后解锁
                    Cache::put('batch_create_robot_job_' . $batchOutboundOrder->id, 1);

                    BatchOutboundOrderCreateRobotOrderJob::dispatch([
                        'admin_id' => 0,
                        'isHold' => false,
                        'batch_outbound_order_id' => $batchOutboundOrder->id,
                    ]);
                } catch (\Exception $e) {
                    Feishu::sendNotifyText('自动确认机器人批次失败，，请检查错误日志：robot-auto-create-pick-batch', Feishu::LEVEL_ERROR, [
                        Feishu::TAG_ROBOT
                    ]);
                    Helper::writeLog('robot-auto-create-pick-batch', '自动确认机器人批次失败，Exception：' . $e->getMessage());
                }
            }

            unset($batchOutboundOrders);
        }
    }
}
// @codingStandardsIgnoreEnd
