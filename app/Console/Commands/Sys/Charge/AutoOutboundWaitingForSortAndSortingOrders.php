<?php

namespace App\Console\Commands\Sys\Charge;

use App\Exceptions\LogicException;
use App\Helper;
use App\Imports\AutoOutboundImport;
use App\OutboundOrder;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * 每天早上根据业务给的表格，对 ON1 仓库「等待分拣」和「分拣中」状态的订单进行出库扣费
 * 流程：
 * 1. 接受一个文件地址，把文件下载下来。
 * 2. 解析文件，得到 [userid1 => [orderId1, orderId2, ...]...] 格式的数组
 * 3. 根据条件查询订单，进行自动出库
 */
// @codingStandardsIgnoreStart
class AutoOutboundWaitingForSortAndSortingOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'auto-outbound-for-waiting-for-sort-and-sorting-orders {--file=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '对 ON1 仓库指定的「等待分拣」和「分拣中」状态的订单进行扣费出库。 也就是绕过分拣、扫描出库的环节。';

    /**
     * Execute the console command.
     * @throws LogicException
     */
    public function handle()
    {
        $file = $this->option('file');

        if (!$file) {
            $this->error('请指定文件路径');
            return;
        }

        // 下载和解析Excel文件
        $this->infoAndLog('正在下载并解析Excel文件...');
        try {
            if (is_string($file)) {
                Storage::put("auto_outbound_waiting_for_sort_and_sorting_orders.xlsx", file_get_contents($file));
            } else {
                throw new \Exception('Invalid file parameter');
            }
        } catch (\Exception $e) {
            $this->infoAndLog('文件下载失败: ' . $e->getMessage(), 'error');
            return;
        }

        // 直接解析Excel数据
        $sheets = Excel::toArray(new AutoOutboundImport(), storage_path('app/auto_outbound_waiting_for_sort_and_sorting_orders.xlsx'));
        $rawData = $sheets[0];

        // 去掉表头
        array_shift($rawData);

        // 过滤掉完全为空的行
        $rawData = array_filter($rawData, function ($row) {
            return !empty(array_filter($row, function ($cell) {
                return !is_null($cell) && trim($cell) !== '';
            }));
        });

        if (empty($rawData)) {
            $this->infoAndLog('文件中没有有效数据', 'error');
            Storage::delete("auto_outbound_order.xlsx");
            return;
        }

        $userIds = array_first($rawData);
        // 去掉用户 id 行
        array_shift($rawData);

        // 构造用户数据
        $usersData = [];
        foreach ($rawData as $raw) {
            foreach ($raw as $key => $orderId) {
                if ($orderId) {
                    $usersData[$userIds[$key]][] = $orderId;
                }
            }
        }

        $userCount = count($usersData);
        $this->infoAndLog("共解析到 {$userCount} 个用户");
        $this->infoAndLog("开始处理订单自动出库");
        $bar = $this->output->createProgressBar($userCount);
        foreach ($usersData as $userId => $orderIds) {
            $orderCount = count($orderIds);
            $this->infoAndLog("用户 {$userId} 有 {$orderCount} 个订单");
            $errCount = 0;
            $processingCount = 0;
            OutboundOrder::query()
                ->whereIn('orderId', $orderIds)
                ->where('user_id', $userId)
                ->whereIn('state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT,
                    OutboundOrder::STATE_SORTING
                ])
                ->chunkById(100, function ($orders) use (&$errCount, &$processingCount) {
                    foreach ($orders as $order) {
                        $this->infoAndLog("开始处理订单：{$order->id} {$order->orderId}");
                        $processingCount++;
                        $this->infoAndLog("正在处理第 {$processingCount} 个订单");
                        try {
                            DB::transaction(function () use ($order) {
                                // 等待分拣，先开始分拣，在完成分拣
                                if (OutboundOrder::STATE_WAITING_FOR_SORT == $order->state) {
                                    $order->runEvent('sort');
                                    $order->runEvent('finish_sort');

                                } elseif (OutboundOrder::STATE_SORTING == $order->state) {
                                    // 分拣中，完成分拣
                                    $order->runEvent('finish_sort');
                                }

                                // 出库扣费
                                $order->scan_order_at = Carbon::now();
                                $order->dimension_unit = 'cm';
                                $order->save();
                                if ($order->canRunEvent('check_finish')) {
                                    $order->runEvent('check_finish');
                                }
                            });
                        } catch (\Throwable $e) {
                            $this->infoAndLog("订单：{$order->id} 处理失败，原因：{$e->getMessage()} {$e->getTraceAsString()}", 'error');
                            $errCount++;
                        }
                    }
                });
            $this->infoAndLog("用户 {$userId} 订单自动出库处理完毕，共处理 {$processingCount} 个订单，失败：{$errCount}个");
            $bar->advance();
            $this->newLine();
        }
        $bar->finish();
        $this->infoAndLog("所有用户订单自动出库处理完毕");
        Storage::delete("auto_outbound_waiting_for_sort_and_sorting_orders.xlsx");
    }

    private function infoAndLog($message, $level = 'info')
    {
        if ('error' == $level) {
            $this->error($message);
        } else {
            $this->info($message);
        }
        Helper::writeLog('auto-outbound-for-users', $message);
    }
}
// @codingStandardsIgnoreEnd
