<?php

namespace App\Console\Commands\Sys\Temu\Check;

use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class OrderPushCheck extends Command
{
    protected $signature = 'sys:temu:check:order-push-check';

    protected $description = '检查temu订单推送情况';

    // 30秒内变更状态的订单，推送通知可能还在队列中，不检查
    public $gapTime = 30;

    public function handle()
    {
        $error = [];
        $warning = [];
        // 检查一件代发订单
        TemuQueryBatchOrderList::query()
            ->where('created_at', '>=', now()->subDays(2)->startOfDay())
            ->withTrashed()
            ->chunkById(500, function ($temuOrders) use (&$error, &$warning) {
                foreach ($temuOrders as $temuOrder) {
                    // 查找原始订单，查看是否需要进行推送判断
                    $order = OutboundOrder::query()
                        ->where('id', $temuOrder->outbound_order_id)
                        ->withTrashed()
                        ->first();

                    if (!$order) {
                        // 这种情况会在另外一个脚本里面判断
                        continue;
                    }
                    // 一定时间内更新的数据，推送可能尚未完成，不进行判断
                    if (now()->diffInSeconds($order->updated_at) < $this->gapTime) {
                        continue;
                    }

                    // 检查订单推送情况
                    $jsonSql = <<<SQL
                        SELECT * FROM temu_query_push_success_logs
                        WHERE append->>'temu_query_order_lists_id' = ?
                    SQL;
                    // 拿取此订单所有推送消息
                    $result = collect(DB::select($jsonSql, [$temuOrder->id]));

                    $statusPushLog = $result->where('push_type', 'bg.certified.warehouse.order.status.change');
                    $deleteLog = $result->filter(function ($log) {
                        return $log->push_type == 'outbound.order.rollback.status.change.push'
                            || $log->push_type == 'confirm.fail.outbound.order.status.change.push'
                            || $log->push_type == 'outbound.order.admin.delete.change.push';
                    });

                    // 如果订单被删除了， 那么应该有一个被删除的推送，删除状态的推送优先于其他状态的判断
                    if (!is_null($order->deleted_at)) {
                        if ($temuOrder->delete_reason == TemuQueryBatchOrderList::DELETE_REASON_TEMU_OPERATION) {
                            // temu取消的订单， 没有推送记录，此处不需要检查
                            continue;
                        }
                        // 循环一下找一下删除状态的推送
                        $isDeletedError = true;
                        $deleteLog->each(function ($log) use (&$isDeletedError, &$error, $temuOrder, $order) {
                            $request = json_decode($log->request, true);

                            // 看下推送状态码是否正常
                            if ($request['orderStatus'] == 99) {
                                $isDeletedError = false;
                            }
                        });
                        if ($isDeletedError) {
                            $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单已经被删除，但是temu订单没有成功的推送删除状态变更的推送记录";
                            continue;
                        }
                    }

                    // 这三种情况，理论上有可能还没开始进行推送，略过这三个状态
                    if (in_array($order->state, [OutboundOrder::STATE_DRAFT, OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_ACCOUNTING_INVENTORY])) {
                        continue;
                    }
                    // 在这种情况下， 肯定有一个订单的推送
                    $pushLog = $result->where('push_type', 'bg.certified.warehouse.order.shippingInfo.push')->first();
                    if (!$pushLog) {
                        // 没有查询到推送记录，那么进行报错
                        $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是没有成功的temu发运信息推送记录";
                        continue;
                    }

                    // 以下状态，至少有一个状态变更的推送
                    if (
                        in_array(
                            $order->state,
                            [
                                OutboundOrder::STATE_FINISHED,
                                OutboundOrder::STATE_SORTED,
                                OutboundOrder::STATE_UNCHARGED,
                                OutboundOrder::STATE_CHARGING
                            ]
                        )
                    ) {
                        // 查看下是否有完成状态的推送
                        if (!$statusPushLog->first()) {
                            // 一个状态变更都没有，则报错
                            $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是没有成功的temu订单状态变更推送记录";
                            continue;
                        }
                    }

                    // 以下状态至少有一个订单完成的状态推送、以及订单信息的推送
                    if ($order->state == OutboundOrder::STATE_FINISHED) {
                        // 循环一下找一下完成状态的推送
                        $isFinishError = true;
                        $statusPushLog->each(function ($log) use (&$isFinishError, &$error, $temuOrder, $order) {
                            $append = json_decode($log->append, true);
                            $request = json_decode($log->request, true);
                            // 跳过其他状态的推送
                            if ($append['toState'] != 'finished') {
                                return;
                            }
                            // 找到推送了，看下推送状态是否正常
                            if ($request['orderStatus'] != 50) {
                                $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，pushId：{$log->push_id}，temu订单状态变更推送记录(finished)，request内的orderStatus 不是50";
                            }
                            $isFinishError = false;
                        });
                        if ($isFinishError) {
                            $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的 finished 状态变更推送记录";
                        }
                        // 订单信息推送
                        $infoPushLog = $result->where('push_type', 'bg.certified.warehouse.outbound.order.info.push')->first();
                        if (!$infoPushLog) {
                            $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的订单信息推送记录";
                        }
                    }

                    // 看一下分拣完成的状态是否有推送，以下状态应该要推送一个分拣完成的状态变更
                    if (
                        in_array(
                            $order->state,
                            [
                                OutboundOrder::STATE_FINISHED,
                                OutboundOrder::STATE_SORTED,
                                OutboundOrder::STATE_UNCHARGED,
                                OutboundOrder::STATE_CHARGING
                            ]
                        )
                    ) {
                        // 循环一下找一下完成状态的推送
                        $isSortedError = true;
                        $statusPushLog->each(function ($log) use (&$isSortedError, &$error, $temuOrder, $order) {
                            $append = json_decode($log->append, true);
                            $request = json_decode($log->request, true);
                            // 跳过其他状态的推送
                            if ($append['toState'] != 'sorted') {
                                return;
                            }
                            // 找到推送了，看下推送状态是否正常
                            if ($request['orderStatus'] != 30) {
                                $error[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，pushId：{$log->push_id}，temu订单状态变更推送记录(sorted)，request内的orderStatus 不是30";
                            }
                            $isSortedError = false;
                        });
                        if ($isSortedError) {
                            $warning[] = "一件代发订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的 sorted 状态变更推送记录";
                        }
                    }
                }
            });

        // 查看三方上传面单
        TemuQueryBulkBatchOrderList::query()
            ->where('created_at', '>=', now()->subDays(2)->startOfDay())
            ->withTrashed()
            ->chunkById(500, function ($temuOrders) use (&$error, &$warning) {
                foreach ($temuOrders as $temuOrder) {
                    // 查找原始订单，查看是否需要进行推送判断
                    $order = OutboundOrder::query()
                        ->where('id', $temuOrder->bulk_outbound_order_id)
                        ->withTrashed()
                        ->first();
                    if (!$order) {
                        // 这种情况会在另外一个脚本里面判断
                        continue;
                    }
                   // 一定时间内更新的数据，推送可能尚未完成，不进行判断
                    if (now()->diffInSeconds($order->updated_at) < $this->gapTime) {
                        continue;
                    }

                    // 检查订单推送情况
                    $jsonSql = <<<SQL
                        SELECT * FROM temu_query_push_success_logs
                        WHERE append->>'temu_query_bulk_order_lists_id' = ?
                    SQL;
                    // 拿取此订单所有推送消息
                    $result = collect(DB::select($jsonSql, [$temuOrder->id]));

                    $statusPushLog = $result->where('push_type', 'bulk.bg.certified.warehouse.order.status.change');
                    $deleteLog = $result->filter(function ($log) {
                        return $log->push_type == 'bulk.outbound.order.rollback.status.change.push'
                            || $log->push_type == 'bulk.confirm.fail.outbound.order.status.change.push'
                            || $log->push_type == 'bulk.outbound.order.admin.delete.change.push';
                    });

                    // 如果订单被删除了， 那么应该有一个被删除的推送，删除状态的推送优先于其他状态的判断
                    if (!is_null($order->deleted_at)) {
                        if ($temuOrder->delete_reason == TemuQueryBulkBatchOrderList::DELETE_REASON_TEMU_OPERATION) {
                            // temu取消的订单， 没有推送记录，此处不需要检查
                            continue;
                        }
                        // 循环一下找一下删除状态的推送
                        $isDeletedError = true;
                        $deleteLog->each(function ($log) use (&$isDeletedError, &$error, $temuOrder, $order) {
                            $request = json_decode($log->request, true);

                            // 看下推送状态码是否正常
                            if ($request['orderStatus'] == 99) {
                                $isDeletedError = false;
                            }
                        });
                        if ($isDeletedError) {
                            $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单已经被删除，但是temu订单没有成功的推送删除状态变更的推送记录";
                            continue;
                        }
                    }

                    // 这三种情况，理论上有可能还没开始进行推送，略过这三个状态
                    if (in_array($order->state, [OutboundOrder::STATE_DRAFT, OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_ACCOUNTING_INVENTORY])) {
                        continue;
                    }

                    // 以下状态，至少有一个状态变更的推送
                    if (
                        in_array(
                            $order->state,
                            [
                                OutboundOrder::STATE_FINISHED,
                                OutboundOrder::STATE_SORTED,
                                OutboundOrder::STATE_UNCHARGED,
                                OutboundOrder::STATE_CHARGING
                            ]
                        )
                    ) {
                        // 查看下是否有完成状态的推送
                        if (!$statusPushLog->first()) {
                            // 一个状态变更都没有，则报错
                            $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是没有成功的temu订单状态变更推送记录";
                            continue;
                        }
                    }

                    // 以下状态至少有一个订单完成的状态推送、以及订单信息的推送
                    if ($order->state == OutboundOrder::STATE_FINISHED) {
                        // 循环一下找一下完成状态的推送
                        $isFinishError = true;
                        $statusPushLog->each(function ($log) use (&$isFinishError, &$error, $temuOrder, $order) {
                            $append = json_decode($log->append, true);
                            $request = json_decode($log->request, true);
                            // 跳过其他状态的推送
                            if ($append['toState'] != 'finished') {
                                return;
                            }
                            // 找到推送了，看下推送状态是否正常
                            if ($request['orderStatus'] != 50) {
                                $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，pushId：{$log->push_id}，temu订单状态变更推送记录(finished)，request内的orderStatus 不是50";
                            }
                            $isFinishError = false;
                        });
                        if ($isFinishError) {
                            $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的 finished 状态变更推送记录";
                        }
                        // 订单信息推送
                        $infoPushLog = $result->where('push_type', 'bulk.bg.certified.warehouse.outbound.order.info.push')->first();
                        if (!$infoPushLog) {
                            $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的订单信息推送记录";
                        }
                    }

                    // 看一下分拣完成的状态是否有推送，以下状态应该要推送一个分拣完成的状态变更
                    if (
                        in_array(
                            $order->state,
                            [
                                OutboundOrder::STATE_FINISHED,
                                OutboundOrder::STATE_SORTED,
                                OutboundOrder::STATE_UNCHARGED,
                                OutboundOrder::STATE_CHARGING
                            ]
                        )
                    ) {
                        // 循环一下找一下完成状态的推送
                        $isSortedError = true;
                        $statusPushLog->each(function ($log) use (&$isSortedError, &$error, $temuOrder, $order) {
                            $append = json_decode($log->append, true);
                            $request = json_decode($log->request, true);
                            // 跳过其他状态的推送
                            if ($append['toState'] != 'sorted') {
                                return;
                            }
                            // 找到推送了，看下推送状态是否正常
                            if ($request['orderStatus'] != 30) {
                                $error[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，pushId：{$log->push_id}，temu订单状态变更推送记录(sorted)，request内的orderStatus 不是30";
                            }
                            $isSortedError = false;
                        });
                        if ($isSortedError) {
                            $warning[] = "三方上传订单：orderListId：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，系统订单状态为：{$order->state}，但是temu订单没有成功的 sorted 状态变更推送记录";
                        }
                    }
                }
            });

        foreach (
            [
                'error'   => Feishu::LEVEL_ERROR,
                'warning' => Feishu::LEVEL_WARN,
            ] as $type => $level
        ) {
            if (count($$type) > 0) {
                $title = '【TEMU订单推送】发现以下问题' . PHP_EOL;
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
