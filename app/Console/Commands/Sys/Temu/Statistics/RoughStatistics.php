<?php

namespace App\Console\Commands\Sys\Temu\Statistics;

use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use App\Services\Notify\TemuNotify;
use Illuminate\Console\Command;

class RoughStatistics extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:temu:stat:rough-statistics';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '统计temu前一天订单以及注册用户数据';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $user = $this->getYesterdayRegisterUser();
        $outBoundOrder = $this->getYesterdayOutBoundOrder();
        $bulkOutBoundOrder = $this->getYesterdayBulkOutBoundOrder();
        $info = $user . $outBoundOrder . $bulkOutBoundOrder;
        $this->info($info);
        // 飞书通知
        TemuNotify::statisticsPush($info);
        return 0;
    }


    /**
     * 获取temu昨天注册用户
     *
     * @return string
     */
    protected function getYesterdayRegisterUser(): string
    {
        // 查询temu昨天注册用户
        $yesterdayRegisterTemuUser = TemuSkuMap::whereBetween('created_at', [
            now()->subDays()->startOfDay(),
            now()->subDays()->endOfDay()
        ])->get();

        if ($yesterdayRegisterTemuUser->isEmpty()) {
            return 'Temu ' . now()->subDays()->format('Y-m-d') . ' 没有注册用户' . PHP_EOL;
        }

        $count = $yesterdayRegisterTemuUser->count();
        $userIds = $yesterdayRegisterTemuUser->pluck('user_id')->implode(',');

        return "Temu " . now()->subDays()->format('Y-m-d') . " 注册用户数：{$count}，用户user_id：{$userIds}" . PHP_EOL;
    }

    /**
     * 获取temu昨天小包类订单信息
     *
     * @return string
     */
    protected function getYesterdayOutBoundOrder(): string
    {
        $message = '';
        // 查询Temu昨天创建小包类订单 不包含创建失败的以及Temu取消的
        $yesterdayOutBoundOrder = TemuQueryBatchOrderList::whereBetween('created_at', [
            now()->subDays()->startOfDay(),
            now()->subDays()->endOfDay()
        ])->get();

        if ($yesterdayOutBoundOrder->isEmpty()) {
            $message .= 'Temu ' . now()->subDays()->format('Y-m-d') . ' 没有创建小包订单' . PHP_EOL;
        } else {
            $count = $yesterdayOutBoundOrder->count();
            $orderIds = $yesterdayOutBoundOrder->pluck('outbound_order_id')->implode(',');
            $message .= "Temu " . now()->subDays()->format('Y-m-d') . " 创建小包订单数：{$count}，订单outbound_order_id：{$orderIds}" . PHP_EOL;
        }
        // 查询昨天出库的小包单数量
        $yesterdayOutBoundOrderShipped = TemuQueryBatchOrderList::whereBetween('updated_at', [
            now()->subDays()->startOfDay(),
            now()->subDays()->endOfDay()
        ])->where('state', TemuQueryBatchOrderList::STATE_SHIPPED)->get();

        if ($yesterdayOutBoundOrderShipped->isEmpty()) {
            $message .= 'Temu ' . now()->subDays()->format('Y-m-d') . ' 没有出库的小包订单' . PHP_EOL;
        } else {
            $count = $yesterdayOutBoundOrderShipped->count();
            $orderIds = $yesterdayOutBoundOrderShipped->pluck('outbound_order_id')->implode(',');
            $message .= "Temu " . now()->subDays()->format('Y-m-d') . " 出库的小包订单数：{$count}，订单outbound_order_id：{$orderIds}" . PHP_EOL;
        }

        return $message;
    }

    /**
     * 获取temu昨天三方面单类订单信息
     *
     * @return string
     */
    protected function getYesterdayBulkOutBoundOrder(): string
    {
        $message = '';
        // 查询 Temu 昨天三方面单类订单 不包含创建失败的以及Temu取消的
        $yesterdayBulkOutBoundOrder = TemuQueryBulkBatchOrderList::whereBetween('created_at', [
            now()->subDays()->startOfDay(),
            now()->subDays()->endOfDay()
        ])->get();

        if ($yesterdayBulkOutBoundOrder->isEmpty()) {
            $message .= 'Temu ' . now()->subDays()->format('Y-m-d') . ' 没有创建三方带面单订单' . PHP_EOL;
        } else {
            $count = $yesterdayBulkOutBoundOrder->count();
            $orderIds = $yesterdayBulkOutBoundOrder->pluck('bulk_outbound_order_id')->implode(',');
            $message .= "Temu " . now()->subDays()->format('Y-m-d') . " 创建三方面单订单数：{$count}，订单outbound_order_id：{$orderIds}" . PHP_EOL;
        }

        // 查询昨天出库的三方带面单数量
        $yesterdayBulkOutBoundOrderShipped = TemuQueryBulkBatchOrderList::whereBetween('updated_at', [
            now()->subDays()->startOfDay(),
            now()->subDays()->endOfDay()
        ])->where('state', TemuQueryBulkBatchOrderList::STATE_SHIPPED)->get();

        if ($yesterdayBulkOutBoundOrderShipped->isEmpty()) {
            $message .= 'Temu ' . now()->subDays()->format('Y-m-d') . ' 没有出库的三方带面单订单' . PHP_EOL;
        } else {
            $count = $yesterdayBulkOutBoundOrderShipped->count();
            $orderIds = $yesterdayBulkOutBoundOrderShipped->pluck('bulk_outbound_order_id')->implode(',');
            $message .= "Temu " . now()->subDays()->format('Y-m-d') . " 出库的三方带面单订单数：{$count}，订单outbound_order_id：{$orderIds}" . PHP_EOL;
        }

        return $message;
    }
}
