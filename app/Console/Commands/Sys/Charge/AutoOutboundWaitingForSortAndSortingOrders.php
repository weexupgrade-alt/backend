<?php

namespace App\Console\Commands\Sys\Charge;

use App\Exceptions\LogicException;
use App\Helper;
use App\Imports\AutoOutboundImport;
use App\OutboundOrder;
use App\User;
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
    protected $signature = 'auto-outbound-for-waiting-for-sort-and-sorting-orders {--file=} {--verify=false}';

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
    public function handle(): int
    {
        $file = $this->option('file');
        $verify = $this->option('verify') == 'true';
        $fileName = md5((string)$file) . '-' . "auto_outbound_order_on1.xlsx";
        $this->infoAndLog($verify);

        if (!$file) {
            $this->error('请指定文件路径');
            return -1;
        }

        // 下载和解析Excel文件
        // $this->infoAndLog('正在下载并解析Excel文件...');
        try {
            if (is_string($file)) {
                Storage::put($fileName, file_get_contents($file));
            } else {
                throw new \Exception('Invalid file parameter');
            }
        } catch (\Exception $e) {
            $this->infoAndLog('文件下载失败: ' . $e->getMessage(), 'error');
            return -2;
        }
        // 直接解析Excel数据
        $sheets = Excel::toArray(new AutoOutboundImport(), storage_path('app/' . $fileName));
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
            Storage::delete($fileName);
            return -3;
        }

        $userIds = array_first($rawData);


        $verifyMsg = '';
        if ($verify) {
            // $this->infoAndLog('开始数据校验...');
            foreach ($userIds as $userId) {
                if ($userId) {
                    $user = User::query()->find($userId);
                    if (!$user) {
                        $verifyMsg .= "客户 {$userId} 不存在 \n";
                    }
                }
            }
        }
        // 去掉用户 id 行
        array_shift($rawData);

        // 构造用户数据
        $usersData = [];
        foreach ($rawData as $raw) {
            foreach ($raw as $key => $orderId) {
                if ($orderId) {
                    if ($verify) {
                        $order = OutboundOrder::query()->where('orderId', $orderId)->first();
                        if (!$order) {
                            $verifyMsg .= "订单 {$orderId} 不存在 \n";
                        }
                    }
                    $usersData[$userIds[$key]][] = $orderId;
                }
            }
        }

        if ($verifyMsg != '') {
            $this->infoAndLog('数据校验失败');
            $this->infoAndLog($verifyMsg, 'error');
            Storage::delete($fileName);
            return -4;
        }
        if ($verify) {
            // 仅验证模式，退出程序
            $this->infoAndLog('数据校验通过');
            Storage::delete($fileName);
            return 0;
        }
        $userCount = count($usersData);
        $this->infoAndLog("共解析到 {$userCount} 个用户");
        // $this->infoAndLog("开始处理订单自动出库");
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
                        // $this->infoAndLog("开始处理订单：{$order->id} {$order->orderId}");
                        $processingCount++;
                        // $this->infoAndLog("正在处理第 {$processingCount} 个订单");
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
            $this->infoAndLog("共处理 {$processingCount} 个订单，失败：{$errCount}个");
            $this->newLine();
        }
        $this->infoAndLog("处理完毕");
        Storage::delete($fileName);
        return 0;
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
