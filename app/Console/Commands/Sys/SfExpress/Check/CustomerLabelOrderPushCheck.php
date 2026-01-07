<?php

namespace App\Console\Commands\Sys\SfExpress\Check;

use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfPushSuccessLog;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

// @codingStandardsIgnoreStart
class CustomerLabelOrderPushCheck extends Command
{
    protected $signature = 'sys:sf:check:custom-order-push-check';


    protected $description = '检查顺丰订单推送情况';

    // 120秒内变更状态的订单，推送通知可能还在队列中，不检查
    public int $gapTime = 120;
    public int $checkDay = 3;


    public function handle(): void
    {
        $error = [];
        $warning = [];
        // 检查三方上传订单推送情况
        SfCustomerLabelOrder::where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
            ->withTrashed()
            ->chunkById(500, function ($sfOrders) use (&$error) {
                /** @var Collection|SfCustomerLabelOrder[] $sfOrders */
                foreach ($sfOrders as $sfOrder) {
                    // 查找至美通系统订单 以至美通系统订单状态来判断是否需要推送顺丰
                    $outboundOrder = OutboundOrder::withTrashed()->find($sfOrder->outbound_order_id);
                    if (!$outboundOrder) {
                        // 这种情况在订单状态脚本里检查
                        continue;
                    }
                    // 一定时间内更新的数据，推送可能尚未完成，不进行判断
                    if (now()->diffInSeconds($outboundOrder->updated_at) < $this->gapTime) {
                        continue;
                    }
                    // 检查订单推送情况：使用推送成功日志（sf_push_success_logs）按 JSON 字段过滤
                    // 由于 append 为 JSON，Laravel 支持 "column->key" 语法
                    $pushSuccessLogs = SfPushSuccessLog::query()
                        ->where('append->sf_customer_label_order_id', $sfOrder->id)
                        ->get();

                    // 如果至美通系统订单处于已取消状态
                    if ($outboundOrder->trashed()) {
                        // 顺丰主动取消的订单，不需要推送取消状态
                        if ($sfOrder->delete_reason == SfCustomerLabelOrder::DELETE_REASON_SF_OPERATION) {
                            continue;
                        }
                        // 优先找一下删除的推送日志
                        // 这里按 push_type 判断：确认失败/系统回滚/管理员删除 三种删除类推送
                        $cancelPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                            return in_array($pushLog->push_type, [
                                SfCustomerLabelOrder:: DELETE_REASON_SYSTEM_CONFIRM_FAIL,
                                SfCustomerLabelOrder:: DELETE_REASON_SYSTEM_ROLLBACK,
                                SfCustomerLabelOrder:: DELETE_REASON_ADMIN_DELETE
                            ], true);
                        });
                        if ($cancelPushLog->isEmpty()) {
                            $error[] = "顺丰三方上传订单ID：{$sfOrder->id}，至美通系统订单ID：{$outboundOrder->id} 系统订单已经被删除，但是SF订单没有成功的推送删除状态变更的推送记录";
                        }
                        continue;
                    }
                    if ($outboundOrder->state == OutboundOrder::STATE_FINISHED) {
                        // 已完成状态的订单，应该有完成状态的推送记录
                        $finishPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                            return $pushLog->push_type == config('sf_express.common_service.customer-label-order-status-change.push_type');
                        });
                        if ($finishPushLog->isEmpty()) {
                            $error[] = "顺丰三方上传订单ID：{$sfOrder->id}，至美通系统订单ID：{$outboundOrder->id} 系统订单已经完成，但是SF订单没有成功的推送完成状态变更的推送记录";
                        }
                        // 已完成的订单应该有订单详情推送记录
                        $detailPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                            return $pushLog->push_type == config('sf_express.common_service.customer-label-order-detail-push.push_type');
                        });
                        if ($detailPushLog->isEmpty()) {
                            $error[] = "顺丰三方上传订单ID：{$sfOrder->id}，至美通系统订单ID：{$outboundOrder->id} 系统订单已经完成，但是SF订单没有成功的推送订单详情的推送记录";
                        }
                    }
                }
            });

        foreach (['error' => Feishu::LEVEL_ERROR, 'warning' => Feishu::LEVEL_WARN,] as $type => $level) {
            if (count($$type) > 0) {
                $title = '【SF单推送】发现以下问题' . PHP_EOL;
                $msg = implode(PHP_EOL . PHP_EOL, $$type);
                $content = $title . $msg;

                // 输出到控制台
                print_r($content);
                echo PHP_EOL;
                Feishu::sendNotifyText($content, $level);
            }
        }
    }
}
// @codingStandardsIgnoreEnd

