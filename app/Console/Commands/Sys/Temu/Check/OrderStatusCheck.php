<?php

namespace App\Console\Commands\Sys\Temu\Check;

use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class OrderStatusCheck extends Command
{
    protected $signature = 'sys:temu:check:order-status-check';

    protected $description = '检查temu订单和主服务订单状态是否一致';

    public $chunkNum = 500;

    // 检查5天内的订单
    public $checkDay = 5;

    // 120秒内变更状态的订单，状态变更可能还在队列中，不检查
    public $gapTime = 120;

    public function handle()
    {
        // 记录错误
        $error = [];
        $checkArr = [
            'temu_query_batch_order_lists' => [
                'model' => TemuQueryBatchOrderList::class,
                'table-key' => 'outbound_order_id',
            ],
            'temu_query_bulk_batch_order_lists' => [
                'model' => TemuQueryCustomerLabelBatchOrderList::class,
                'table-key' => 'bulk_outbound_order_id',
            ],
        ];
        foreach ($checkArr as $table => $model) {
            $modelName = $model['model'];
            // 拿取temu订单
            $modelName::query()
                ->where('created_at', '>=', now()->subDays($this->checkDay)->startOfDay())
                ->withTrashed()
                ->chunkById($this->chunkNum, function ($items) use (&$error, $model, $table) {
                    // 拿取系统内订单
                    $orders = OutboundOrder::query()
                        ->whereIn('id', $items->pluck($model['table-key'])->unique()->toArray())
                        ->withTrashed()
                        ->get()
                        ->keyBy('id');
                    // 获取temu订单状态
                    $stateList = TemuQueryBatchOrderList::getStatesList();

                    foreach ($items as $item) {
                        // 首先判断个基础的状态
                        if (!in_array($item->state, $stateList)) {
                            $error[] = "表：{$table}，对应id：{$item->id}，状态为：{$item->state}，此状态不存在于状态列表内";
                            continue;
                        }

                        // 查看对应系统订单是否存在
                        if (empty($orders[$item->{$model['table-key']}])) {
                            $error[] = "表：{$table}，对应id：{$item->id}，系统订单id：{$item->{$model['table-key']}}，没有查找到系统订单";
                            continue;
                        }
                        $order = $orders[$item->{$model['table-key']}];

                        // 开始进行判断
                        list($state, $msg) = $this->stateJudge($item, $order, $table, $model['table-key']);
                        if (!$state) {
                            // 第一次判断出错可能会存在并发原因，刷新数据，再次进行判断
                            $item->refresh();
                            $order->refresh();

                            list($state, $msg) = $this->stateJudge($item, $order, $table, $model['table-key']);
                            if (!$state) {
                                // 第二次还是没有判断中，那么提交错误
                                $error[] = $msg;
                            }
                        }
                    }
                });
        }

        if (count($error) > 0) {
            $title = '【TEMU状态检查】发现以下问题' . PHP_EOL;
            $msg = implode(PHP_EOL . PHP_EOL, $error);
            $content = $title . $msg;

            // 输出到控制台
            print_r($content);
            Feishu::sendNotifyText($content, Feishu::LEVEL_ERROR);
        }
    }

    public function stateJudge($temuOrder, $order, $table, $tableKey)
    {
        // 先看下删除情况
        if ($temuOrder->state == TemuQueryBatchOrderList::STATE_CANCELLED) {
            // 订单删除，那么temu 和系统订单都应该被删除了
            if (is_null($temuOrder->deleted_at) || is_null($order->deleted_at)) {
                // 两者都应该不为null 才对，抛出异常
                return [
                    false,
                    "表：{$table}，对应id：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，已经是：{$temuOrder->state} 状态，但是两个订单有一个没有被删除",
                ];
            }
        }
        // 一定时间内更新的数据，队列可能尚未完成，不进行判断
        if (now()->diffInSeconds($order->updated_at) < $this->gapTime) {
            return [true, ''];
        }
        // temu订单完成，系统内订单也应该完成
        if ($temuOrder->state == TemuQueryBatchOrderList::STATE_SHIPPED) {

            if ($order->state != OutboundOrder::STATE_FINISHED) {
                return [
                    false,
                    "表：{$table}，对应id：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，两者状态不同：{$temuOrder->state}、{$order->state}",
                ];
            }
        }
        if ($temuOrder->state == TemuQueryBatchOrderList::STATE_SORTED) {
            if (!in_array($order->state, [OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED, OutboundOrder::STATE_CHARGING, OutboundOrder::STATE_WAITING_FOR_MEASUREMENT])) { // 一件代发、三方上传状态流转都统一为已分拣
                return [
                    false,
                    "表：{$table}，对应id：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，两者状态不同：{$temuOrder->state}、{$order->state}",
                ];
            }
        }
        if ($temuOrder->state == TemuQueryBatchOrderList::STATE_ACCEPTED) {
            // 一般情况下，temu订单状态为已接单，系统订单状态应该为待分拣 ，但是机器人拣货可能会卡在 sorting 状态
            if (!in_array($order->state, [OutboundOrder::STATE_CONFIRMING, OutboundOrder::STATE_ACCOUNTING_INVENTORY, OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTING])) {
                return [
                    false,
                    "表：{$table}，对应id：{$temuOrder->id}，batch_order_no：{$temuOrder->batch_order_no}，系统订单id：{$order->id}：{$order->orderId}，两者状态不同：{$temuOrder->state}、{$order->state}",
                ];
            }
        }
        return [true, ''];
    }
}

// @codingStandardsIgnoreEnd
