<?php

namespace App\Console\Commands\Sys\SfExpress\Check;

use App\LockableOrder;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use App\ShippingOrder;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class TransferOrderStatusCheck extends Command
{
    protected $signature = 'sys:sf:check:transfer-order-status-check';

    protected $description = '检查SF批量中转订单和主服务订单状态是否一致';

    public int $chunkNum = 500;

    // 检查5天内的订单
    public int $checkDay = 7;

    // 120秒内变更状态的订单，状态变更可能还在队列中，不检查
    public int $gapTime = 120;

    public function handle(): void
    {
        // 记录错误
        $error = [];

        SfTransferOrder::where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
            ->withTrashed()
            ->chunkById($this->chunkNum, function ($sfTransferOrders) use (&$error) {
                $outboundOrders = OutboundOrder::query()
                    ->whereIn('id', $sfTransferOrders->pluck('outbound_order_id')->unique()->toArray())
                    ->withTrashed()
                    ->get()
                    ->keyBy('id');
                $stateList = SfTransferOrder::getStatesList();

                /** @var SfTransferOrder[] $sfTransferOrders */
                foreach ($sfTransferOrders as $sfTransferOrder) {
                    // 判断一下基础状态
                    if (!in_array($sfTransferOrder->state, $stateList)) {
                        $error[] = "SF批量中转订单表：sf_transfer_orders，对应id：{$sfTransferOrder->id}，状态为：{$sfTransferOrder->state}，此状态不存在于状态列表内";
                        continue;
                    }

                    // 查找至美通系统订单是否存在
                    $outboundOrder = $outboundOrders->get($sfTransferOrder->outbound_order_id);
                    if (!$outboundOrder) {
                        $error[] = "SF批量中转订单表：sf_transfer_orders，对应id：{$sfTransferOrder->id}，关联的至美通系统订单id：{$sfTransferOrder->outbound_order_id}，在系统内不存在";
                        // 系统订单不存在，避免后续空对象访问
                        continue;
                    }

                    // 一定时间内更新的数据，队列可能尚未完成，不进行判断（SF 或 系统订单任一处于保护期都跳过）
                    if (now()->diffInSeconds($sfTransferOrder->updated_at) < $this->gapTime || now()->diffInSeconds($outboundOrder->updated_at) < $this->gapTime) {
                        continue;
                    }

                    // 判断删除状态
                    if ($sfTransferOrder->state === SfTransferOrder::STATE_CANCELLED) {
                        // 两边都应该为已删除（软删）
                        if (is_null($sfTransferOrder->deleted_at) || is_null($outboundOrder->deleted_at)) {
                            // 两者有一个不为已取消状态
                            $error[] = "SF批量中转订单表：sf_transfer_orders，对应id：{$sfTransferOrder->id}，状态为已取消，但关联的至美通系统订单id：{$sfTransferOrder->outbound_order_id}，两者删除状态不一致";
                        }
                        continue;
                    }

                    // 判断完成状态
                    if ($sfTransferOrder->state === SfTransferOrder::STATE_SHIPPED) {
                        if ($outboundOrder->state !== ShippingOrder::STATE_FINISHED) {
                            $error[] = "SF批量中转订单表：sf_transfer_orders，对应id：{$sfTransferOrder->id}，状态为{$sfTransferOrder->state}，但关联的至美通系统订单id：{$sfTransferOrder->outbound_order_id}，状态为：{$outboundOrder->state}，两者状态不一致";
                        }
                        continue;
                    }

                    // 判断接单状态
                    if ($sfTransferOrder->state === SfTransferOrder::STATE_ACCEPTED) {
                        if (
                            !in_array($outboundOrder->state, [
                                LockableOrder::STATE_CONFIRMING,
                                LockableOrder::STATE_ACCOUNTING_INVENTORY,
                                LockableOrder::STATE_WAITING_FOR_SORT,
                                ShippingOrder::STATE_WAITING_FOR_SUB_BOX,
                                ShippingOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
                                ShippingOrder::STATE_WAITING_FOR_PACKING_SLIP,
                                ShippingOrder::STATE_WAITING_FOR_TRACKING,
                                ShippingOrder::STATE_WAITING_FOR_SHIP,
                                ShippingOrder::STATE_UNCHARGED,
                                ShippingOrder::STATE_CHARGING,
                                ShippingOrder::STATE_WAITING_FOR_MEASUREMENT
                            ])
                        ) {
                            $error[] = "SF批量中转订单表：sf_transfer_orders，对应id：{$sfTransferOrder->id}，状态为{$sfTransferOrder->state}，但关联的至美通系统订单id：{$sfTransferOrder->outbound_order_id}，状态为：{$outboundOrder->state}，两者状态不一致";
                        }
                    }
                }
            });

        if (count($error) > 0) {
            $title = '【SF批量中转订单状态检查】发现以下问题' . PHP_EOL;
            $msg = implode(PHP_EOL . PHP_EOL, $error);
            $content = $title . $msg;

            // 输出到控制台
            print_r($content);
            Feishu::sendNotifyText($content, Feishu::LEVEL_ERROR);
        }
    }
}
// @codingStandardsIgnoreEnd

