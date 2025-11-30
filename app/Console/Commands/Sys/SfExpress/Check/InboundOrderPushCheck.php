<?php

namespace App\Console\Commands\Sys\SfExpress\Check;

use App\InboundOrderStocktake;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfPushSuccessLog;
use App\InboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

// @codingStandardsIgnoreStart
class InboundOrderPushCheck extends Command
{
    protected $signature = 'sys:sf:check:inbound-order-push-check';


    protected $description = '检查顺丰入库单订单推送情况';

    // 120秒内变更状态的订单，推送通知可能还在队列中，不检查
    public int $gapTime = 120;
    // 检查100天内的订单
    public int $checkDay = 100;

    public function handle(): void
    {
        $error = [];
        $warning = [];
        // 检查三方上传订单推送情况
        SfInboundOrder::withTrashed()->where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
            ->chunkById(500, function ($sfOrders) use (&$error) {
                /** @var Collection|SfInboundOrder[] $sfOrders */
                foreach ($sfOrders as $sfOrder) {
                    // 查找至美通系统订单 以至美通系统订单状态来判断是否需要推送顺丰
                    $inboundOrder = InboundOrder::withTrashed()->find($sfOrder->inbound_order_id);
                    if (!$inboundOrder) {
                        // 这种情况在订单状态脚本里检查
                        continue;
                    }
                    // 一定时间内更新的数据，推送可能尚未完成，不进行判断
                    if (now()->diffInSeconds($inboundOrder->updated_at) < $this->gapTime) {
                        continue;
                    }
                    // 检查订单推送情况：使用推送成功日志（sf_push_success_logs）按 JSON 字段过滤
                    // 由于 append 为 JSON，Laravel 支持 "column->key" 语法
                    $pushSuccessLogs = SfPushSuccessLog::query()
                        ->where('append->sf_inbound_order_id', $sfOrder->id)
                        ->get();

                    // 如果至美通系统订单处于已取消状态
                    if ($inboundOrder->trashed() && $sfOrder->state == SfInboundOrder::STATE_CANCELLED) {
                        // 顺丰主动取消的订单，不需要推送取消状态
                        continue;
                    }

                    // 如果至美通系统订单处，上架状态的订单，应该有上架状态的推送记录
                    // 快递类型-快递类型 应该有  卸货 + 收货 + 上架 的推送记录 同时需要获取获取上架了几次就有几次记录
                    // 快递类型-非快递类型 应该有 预约 + 卸货 + 收货 + 上架 的推送记录 同时需要获取获取上架了几次就有几次记录
                    if ($inboundOrder->state == InboundOrder::STATE_ON_SHELVES) {
                        // 预约状态判断
                        if ($inboundOrder->entry_type != InboundOrder::TYPE_EXPRESS) {// 非快递类型
                            // 应该有预约记录
                            $finishPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                                $targetPushType = config('sf_express.common_service.inbound-order-status-change.push_type');
                                $isPushType = ($pushLog->push_type == $targetPushType);
                                $logState = data_get($pushLog, 'append.toSfState');
                                $isState = ($logState == SfInboundOrder::STATE_SF_ARRIVED);
                                return $isPushType && $isState;
                            });
                            if ($finishPushLog->isEmpty()) {
                                $error[] = "顺丰入库单订单ID：{$sfOrder->id}，至美通系统订单ID：{$inboundOrder->id} 系统订单已经预约过，但是SF订单没有成功的推送预约状态的推送记录";
                            }
                        }

                        // 获取当前订单上架了几次
                        $count = InboundOrderStocktake::query()
                            ->where('source_id', $inboundOrder->id)
                            ->where('status', InboundOrderStocktake::STATUS_FINISHED)
                            ->count();
                        // 上架会推送 卸货 + 收货 + 上架 的推送记录，会根据上架了多少次推送多少次
                        //    public const STATE_SF_UNLOAD = '20';//3.23 入库卸货回传
                        //    public const STATE_SF_RECEIVED = '30';//3.24 入库收货回传
                        //    public const STATE_SF_SHELVED = '40';//3.25 入库上架回传
                        // 过滤出所有 上架(SHELVED = 40) 的推送记录
                        $requiredStates = [
                            SfInboundOrder::STATE_SF_UNLOAD   => '卸货',
                            SfInboundOrder::STATE_SF_RECEIVED => '收货',
                            SfInboundOrder::STATE_SF_SHELVED  => '上架',
                        ];
                        foreach ($requiredStates as $state => $label) {
                            // 统计该状态的推送记录
                            $stateLogs = $pushSuccessLogs->filter(function ($pushLog) use ($state) {
                                $targetPushType = config('sf_express.common_service.inbound-order-status-change.push_type');
                                $isPushType = ($pushLog->push_type == $targetPushType);
                                $append = $pushLog->append;
                                if (is_string($append)) {
                                    $append = json_decode($append, true) ?: [];
                                } elseif (is_object($append)) {
                                    $append = (array) $append;
                                } elseif (!is_array($append)) {
                                    $append = [];
                                }
                                $logState = data_get($append, 'toSfState', '');
                                return $isPushType && $logState == $state;
                            });
                            // 情况 1：没有推送该状态
                            if ($stateLogs->isEmpty()) {
                                $error[] = "顺丰入库单订单ID：{$sfOrder->id}，至美通系统订单ID：{$inboundOrder->id} ,系统已上架 {$count} 次，但 SF 没有任何 {$label} 状态({$state}) 的成功推送记录";
                                continue;
                            }
                            // 情况 2：推送次数小于应该推送次数
                            $pushCount = $stateLogs->count();
                            if ($pushCount < $count) {
                                $error[] = "顺丰入库单订单ID：{$sfOrder->id}，至美通系统订单ID：{$inboundOrder->id} ,系统上架次数为 {$count} 次，但 SF {$label} 状态({$state}) 推送成功次数为 {$pushCount} 次";
                            }
                        }


                        // 完成关单 SfInboundOrder->close_date is not null 则应该有关单推送
                        if ($sfOrder->close_date != null) {
                            $finishPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                                return $pushLog->push_type == config('sf_express.common_service.sf-inbound-order-detail-push.push_type');
                            });
                            if ($finishPushLog->isEmpty()) {
                                $error[] = "顺丰入库单订单ID：{$sfOrder->id}，至美通系统订单ID：{$inboundOrder->id} 系统订单已经关单，但是SF订单没有成功的推送关单详细的推送记录";
                            }
                        } elseif ($sfOrder->put_away_date && now()->diffInDays($sfOrder->put_away_date) > 15) {
                            // 当前时间大于15天，则应该有关单推送
                            $finishPushLog = $pushSuccessLogs->filter(function ($pushLog) {
                                return $pushLog->push_type == config('sf_express.common_service.sf-inbound-order-detail-push.push_type');
                            });
                            if ($finishPushLog->isEmpty()) {
                                $error[] = "顺丰入库单订单ID：{$sfOrder->id}，至美通系统订单ID：{$inboundOrder->id} 系统订单已经上架15天，但是SF订单没有成功的推送关单详细的推送记录";
                            }
                        }
                    }
                }
            });

        foreach (['error' => Feishu::LEVEL_ERROR, 'warning' => Feishu::LEVEL_WARN,] as $type => $level) {
            if (count($$type) > 0) {
                $title = '【SF入库单单推送】发现以下问题' . PHP_EOL;
                $msg = implode(PHP_EOL . PHP_EOL, $$type);
                $content = $title . $msg;

                // 输出到控制台
                print_r($content);
                echo PHP_EOL;
                //Feishu::sendNotifyText($content, $level);
            }
        }
    }
}
// @codingStandardsIgnoreEnd
