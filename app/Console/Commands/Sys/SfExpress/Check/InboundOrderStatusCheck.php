<?php

namespace App\Console\Commands\Sys\SfExpress\Check;

use App\InboundOrder;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class InboundOrderStatusCheck extends Command
{
    protected $signature = 'sys:sf:check:inbound-order-status-check';

    protected $description = '检查SF入库单单和主服务订单状态是否一致';

    public int $chunkNum = 500;

    // 检查100天内的订单
    public int $checkDay = 100;

    // 120秒内变更状态的订单，状态变更可能还在队列中，不检查
    public int $gapTime = 120;

    public function handle(): void
    {
        // 记录错误
        $error = [];

        SfInboundOrder::withTrashed()->where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
            ->chunkById($this->chunkNum, function ($sfOrders) use (&$error) {
                $inboundOrders = InboundOrder::withTrashed()
                    ->whereIn('id', $sfOrders->pluck('inbound_order_id')->unique()->toArray())
                    ->get()
                    ->keyBy('id');
                $stateList = SfInboundOrder::getStatesList();

                /** @var SfInboundOrder[] $sfOrders */
                foreach ($sfOrders as $sfOrder) {
                    // 判断一下基础状态
                    if (!in_array($sfOrder->state, $stateList)) {
                        $error[] = "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为：{$sfOrder->state}，此状态不存在于状态列表内";
                        continue;
                    }

                    // 查找至美通系统订单是否存在
                    $inboundOrder = $inboundOrders->get($sfOrder->inbound_order_id);
                    if (!$inboundOrder) {
                        $error[] = "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，关联的至美通系统订单id：{$sfOrder->inbound_order_id}，在系统内不存在";
                        // 系统订单不存在，避免后续空对象访问
                        continue;
                    }

                    // 一定时间内更新的数据，队列可能尚未完成，不进行判断（SF 或 系统订单任一处于保护期都跳过）
                    if (now()->diffInSeconds($sfOrder->updated_at) < $this->gapTime || now()->diffInSeconds($inboundOrder->updated_at) < $this->gapTime) {
                        continue;
                    }

                    // 判断删除状态
                    if ($sfOrder->state === SfInboundOrder::STATE_CANCELLED) {
                        // 两边都应该为已删除（软删）
                        if (is_null($sfOrder->deleted_at) || is_null($inboundOrder->deleted_at)) {
                            // 两者有一个不为已取消状态
                            $error[] = "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为已取消，但关联的至美通系统订单id：{$sfOrder->inbound_order_id}，两者删除状态不一致";
                        }
                        continue;
                    }

                    // 判断完成状态
                    if ($sfOrder->state === SfInboundOrder::STATE_ON_SHELVES) {
                        if ($inboundOrder->state !== InboundOrder::STATE_ON_SHELVES) {
                            $error[] = "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$sfOrder->inbound_order_id}，状态为：{$inboundOrder->state}，两者状态不一致";
                        }
                        continue;
                    }

                    // 判断接单状态
                    if ($sfOrder->state === SfInboundOrder::STATE_ACCEPTED) {
                        if (
                            !in_array($inboundOrder->state, [
                                InboundOrder::STATE_SHIPPING,
                                InboundOrder::STATE_CONFIRMED,
                                InboundOrder::STATE_DRAFT,
                            ])
                        ) {
                            $error[] = "SF订单表：sf_inbound_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$sfOrder->inbound_order_id}，状态为：{$inboundOrder->state}，两者状态不一致";
                        }
                    }
                }
            });

        if (count($error) > 0) {
            $title = '【SF状态检查】发现以下问题' . PHP_EOL;
            $msg = implode(PHP_EOL . PHP_EOL, $error);
            $content = $title . $msg;

            // 输出到控制台
            print_r($content);
            Feishu::sendNotifyText($content, Feishu::LEVEL_ERROR);
        }
    }
}
// @codingStandardsIgnoreEnd

