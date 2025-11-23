<?php

namespace App\Console\Commands\Sys\SfExpress\Check;

use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class CustomerLabelOrderStatusCheck extends Command
{
    protected $signature = 'sys:sf:check:order-status-check';

    protected $description = '检查SF订单和主服务订单状态是否一致';

    public int $chunkNum = 500;

    // 检查5天内的订单
    public int $checkDay = 100;

    // 120秒内变更状态的订单，状态变更可能还在队列中，不检查
    public int $gapTime = 120;

    public function handle(): void
    {
        // 记录错误
        $error = [];

        SfCustomerLabelOrder::where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
            ->withTrashed()
            ->chunkById($this->chunkNum, function ($sfOrders) use (&$error) {
                $outboundOrders = OutboundOrder::query()
                    ->whereIn('id', $sfOrders->pluck('outbound_order_id')->unique()->toArray())
                    ->withTrashed()
                    ->get()
                    ->keyBy('id');
                $stateList = SfCustomerLabelOrder::getStatesList();

                /** @var SfCustomerLabelOrder[] $sfOrders */
                foreach ($sfOrders as $sfOrder) {
                    // 判断一下基础状态
                    if (!in_array($sfOrder->state, $stateList)) {
                        $error[] = "SF订单表：sf_customer_label_orders，对应id：{$sfOrder->id}，状态为：{$sfOrder->state}，此状态不存在于状态列表内";
                        continue;
                    }

                    // 查找至美通系统订单是否存在
                    $outboundOrder = $outboundOrders->get($sfOrder->outbound_order_id);
                    if (!$outboundOrder) {
                        $error[] = "SF订单表：sf_customer_label_orders，对应id：{$sfOrder->id}，关联的至美通系统订单id：{$sfOrder->outbound_order_id}，在系统内不存在";
                        // 系统订单不存在，避免后续空对象访问
                        continue;
                    }

                    // 一定时间内更新的数据，队列可能尚未完成，不进行判断（SF 或 系统订单任一处于保护期都跳过）
                    if (now()->diffInSeconds($sfOrder->updated_at) < $this->gapTime || now()->diffInSeconds($outboundOrder->updated_at) < $this->gapTime) {
                        continue;
                    }

                    // 判断删除状态
                    if ($sfOrder->state === SfCustomerLabelOrder::STATE_CANCELLED) {
                        // 两边都应该为已删除（软删）
                        if (is_null($sfOrder->deleted_at) || is_null($outboundOrder->deleted_at)) {
                            // 两者有一个不为已取消状态
                            $error[] = "SF订单表：sf_customer_label_orders，对应id：{$sfOrder->id}，状态为已取消，但关联的至美通系统订单id：{$sfOrder->outbound_order_id}，两者删除状态不一致";
                        }
                        continue;
                    }

                    // 判断完成状态
                    if ($sfOrder->state === SfCustomerLabelOrder::STATE_SHIPPED) {
                        if ($outboundOrder->state !== OutboundOrder::STATE_FINISHED) {
                            $error[] = "SF订单表：sf_customer_label_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$sfOrder->outbound_order_id}，状态为：{$outboundOrder->state}，两者状态不一致";
                        }
                        continue;
                    }

                    // 判断接单状态
                    if ($sfOrder->state === SfCustomerLabelOrder::STATE_ACCEPTED) {
                        if (
                            !in_array($outboundOrder->state, [
                                OutboundOrder::STATE_CONFIRMING,
                                OutboundOrder::STATE_ACCOUNTING_INVENTORY,
                                OutboundOrder::STATE_WAITING_FOR_SORT,
                                OutboundOrder::STATE_SORTING,
                                OutboundOrder::STATE_SORTED,
                                OutboundOrder::STATE_UNCHARGED,
                                OutboundOrder::STATE_CHARGING,
                                OutboundOrder::STATE_WAITING_FOR_MEASUREMENT
                            ])
                        ) {
                            $error[] = "SF订单表：sf_customer_label_orders，对应id：{$sfOrder->id}，状态为{$sfOrder->state}，但关联的至美通系统订单id：{$sfOrder->outbound_order_id}，状态为：{$outboundOrder->state}，两者状态不一致";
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

