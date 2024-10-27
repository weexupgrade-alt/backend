<?php

namespace App\Console\Commands\Ones;

use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RepairOutboundOrderIsPackage extends Command
{
    protected $signature = 'move:repair-outbound-order-is-package';

    protected $description = '把 出库表 表里面的是否使用包材修复为正确是值';

    public function handle(): void
    {
        // 不限制内存
        ini_set('memory_limit', '-1');
        //设置时间
        $date = '2024-10-17 18:00:00';
        //查询数据多少条
        $count = OutboundOrder::query()
            ->where('is_package', false)
            ->whereNotNull('package_type')
            ->where('state', '!=', 'finished')
            ->where('package_type', '!=', 'package')
            ->where('created_at', '>=', $date)
            ->count();
        $this->infoAndLog("需要修复的数据总数：{$count}");
        //询问是否需要执行
        if (!$this->confirm('确定要执行修复出库订单是否使用包材字段吗？')) {
            return;
        }
        $this->infoAndLog('开始修复数据...');

        $sum = 0;
        OutboundOrder::query()
            ->where('is_package', false)
            ->whereNotNull('package_type')
            ->where('state', '!=', 'finished')
            ->where('package_type', '!=', 'package')
            ->where('created_at', '>=', $date)
            ->chunkById(1000, function ($orders) use (&$sum) {
                try {
                    \DB::transaction(function () use ($sum, $orders) {
                        //数据更新为t
                        foreach ($orders as $order) {
                            DB::table('outbound_orders')
                                ->where('id', $order->id)
                                ->update([
                                    'is_package' => true,
                                ]);
                            $sum++;
                        }
                        //记录修复的数据id
                        \App\Helper::writeLog(
                            'repair-outbound-order-is-package',
                            '修复的数据id：' . json_encode($orders->pluck('id')->toArray())
                        );
                        $this->infoAndLog("已修复数据：{$sum}");
                    });
                } catch (Throwable $e) {
                    $this->infoAndLog('写入出库订单修复使用包材字段出现异常：' . $e->getMessage());
                }
            });
        $this->infoAndLog('修复数据完成！');
        //检查数据是否修复完成
        $count = OutboundOrder::query()
            ->where('is_package', false)
            ->whereNotNull('package_type')
            ->where('state', '!=', 'finished')
            ->where('package_type', '!=', 'package')
            ->where('created_at', '>=', $date)
            ->count();
        if ($count > 0) {
            $this->infoAndLog("还有{$count}条数据未修复，请重新执行命令！");
            return;
        }
    }

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('repair-outbound-order-is-package', $message);
    }
}
