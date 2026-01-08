<?php

namespace App\Console\Commands\Sys\Robot;

use App\Commodity;
use App\Helper;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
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

        $batchOutboundOrders = [];

        // 统一查询所有等待拣货的可机器人拣货订单，不再按订单类型区分
        $query = OutboundOrder::query()
            ->whereNotIn('shipping_channel_key', $this->ignoreShippingChannelKeys)
            ->where('warehouse_id', $warehouseId)
            ->where('state', OutboundOrder::STATE_WAITING_FOR_SORT)
            ->where('is_robot_pickable', true)
            ->orderBy('created_at', 'asc')
            ->with(['backlogs.container']);

        $query->chunkById($this->ordersLimit, function ($orders) use ($warehouseId, &$batchOutboundOrders) {
            Helper::writeLog('robot-auto-create-pick-batch', '自动创建机器人批次');
            Helper::writeLog('robot-auto-create-pick-batch', '订单总数：' . $orders->count());

            try {
                \DB::transaction(function () use ($orders, $warehouseId, &$batchOutboundOrders) {
                    $areaRack = 0;
                    $areaStack = 0;
                    $availableOrders = collect([]);
                    $layer = [];

                    foreach ($orders as $order) {
                        Helper::writeLog('robot-auto-create-pick-batch', '开始处理订单：' . $order->orderId . '，状态：' . $order->state . '， 渠道：' . $order->shipping_channel_key . ', 机器人可拣货：' . $order->is_robot_pickable);

                        // 校验：如果订单有 label ，但是未打水印，不能创建批次
                        if ($order->label_image_url && !$order->isWatermarked()) {
                            $order->labelImageWatermarkByKafka();
                            // 有库存但是没有打水印，属于异常情况，需要飞书通知，排查原因
                            // @codingStandardsIgnoreLine
                            Feishu::sendNotifyText('订单 ' . $order->orderId . ' 库存充足但是没有打水印，不能创建批次，请排查原因', Feishu::LEVEL_WARN, [Feishu::TAG_WATERMARK]);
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
                            $storageArea = Commodity::getOutboundAreaStatic($item->commodity_id, $warehouseId);
                            if (Warehouse::AREA_RACK == $storageArea) {
                                $areaRack++;
                            } elseif (Warehouse::AREA_STACK == $storageArea) {
                                $areaStack++;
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

                        // 收集储位层级信息
                        foreach ($order->backlogs as $backlog) {
                            $layer[] = $backlog->container->layer;
                        }
                        $layer = array_values(array_unique($layer));

                        $availableOrders->push($order);
                    }

                    // 如果有订单，则创建机器人拣货批次
                    if ($availableOrders->count() > 0) {
                        $batch = new OutboundOrderPickingBatch();
                        $batch->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
                        $batch->layer = $layer;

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

        Helper::writeLog('robot-auto-create-pick-batch', '已完成机器人批次创建，总数：' . count($batchOutboundOrders));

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
    }
}
// @codingStandardsIgnoreEnd
