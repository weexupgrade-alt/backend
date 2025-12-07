<?php

namespace App\Console\Commands\Manuals\Clear\Clearlabel;

use App\BackendTask;
use App\Helper;
use App\Models\MigrationLabelImageUrlLogs;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OSS\Credentials\StaticCredentialsProvider;
use OSS\OssClient;

// @codingStandardsIgnoreStart
class TimeClearLabelOss extends Command
{
    protected $signature = 'one:release:clear-label-oss:clear-label-oss-20251112 {--date=}';

    protected $description = '每天早上8点自动清理3年前订单的label相关数据，如果date写入的有数据，则以这个数据为起点开始清理';

    private $ossClient;
    private $ossBucket;

    private $deletePrefix = 'ready-to-delete';
    public $threeYearsAgeStartAt;
    public $threeYearsAgeEndAt;

    public $auditsTableName1 = null;
    public $auditsTableName2 = null;

    public function initOssClient()
    {
        // 初始化oss库
        $accessKeyId = config('filesystems.disks.oss.access_key');
        $accessKeySecret = config('filesystems.disks.oss.secret_key');
        $endpoint = config('filesystems.disks.oss.endpoint');
        $region = config('filesystems.disks.oss.region');
        $this->ossBucket = config('filesystems.disks.oss.bucket');

        $this->ossClient = new \OSS\OssClient([
            "provider" => new StaticCredentialsProvider($accessKeyId, $accessKeySecret),
            "endpoint" => $endpoint,
            "signatureVersion" => OssClient::OSS_SIGNATURE_VERSION_V4,
            "region" => $region
        ]);
    }

    public function initDeletePreFix()
    {
        $nowYears = (int) date('Y', strtotime($this->threeYearsAgeStartAt));
        $this->deletePrefix = 'ready-to-delete-' . $nowYears . '/';
    }

    public function initAuditsTableName()
    {
        // 这里需要做一系列的判断，根据当前时间来决定拿哪些审计表
        $nowYears = (int) date('Y', strtotime($this->threeYearsAgeStartAt));
        if ($nowYears < 2022) {
            $this->auditsTableName1 = 'audits';
        } elseif ($nowYears == 2022) {
            $this->auditsTableName1 = 'audits';
            $this->auditsTableName2 = 'audits_2023';
        } else {
            $this->auditsTableName1 = 'audits_' . $nowYears;
            $this->auditsTableName2 = 'audits_' . ($nowYears + 1);
        }
    }

    public function handle()
    {
        DB::statement('SET statement_timeout = 0;');

        // 处理基础数据
        $nowDate = date('Y-m-d');
        $commandDate = $this->option('date');
        $date = $commandDate ?: $nowDate;
        // 使用 carbon 格式化下时间，日期减3年
        $this->threeYearsAgeEndAt = Carbon::parse($date)->subYears(3)->format('Y-m-d') . ' 00:00:00';
        // 使用 carbon 格式化下时间，日期减3年再减3天
        $this->threeYearsAgeStartAt = Carbon::parse($date)->subYears(3)->subDays(3)->format('Y-m-d') . ' 00:00:00';

        // 记录运行时间
        $startDay = date('Y-m-d H:i:s');
        $startTime = microtime(true);
        // 初始化oss库
        $this->initOssClient();
        // 整理审计表名称
        $this->initAuditsTableName();
        // 初始化删除目录
        $this->initDeletePreFix();
        // 首先处理订单
        list($orderCount, $orderLabelCount) = $this->handleOrders();
        // 随后处理异步任务里面的label
        list($backendTaskCount, $backendTaskLabelCount) = $this->handleBackendTask();

        $this->recordLog("总计查询订单数量：{$orderCount}", 'info');
        $this->recordLog("总计查询异步任务数量：{$backendTaskCount}", 'info');
        $this->recordLog("总计处理订单label数量：{$orderLabelCount}", 'info');
        $this->recordLog("总计处理异步任务label数量：{$backendTaskLabelCount}", 'info');

        $this->recordLog("总计处理订单和异步任务数量：" . ($orderCount + $backendTaskCount), 'info');
        $this->recordLog('总计处理label数量：' . ($orderLabelCount + $backendTaskLabelCount), 'info');

        $endTime = microtime(true);
        $endDay = date('Y-m-d H:i:s');
        $startOrderAt = $this->threeYearsAgeStartAt;
        $endOrderAt = $this->threeYearsAgeEndAt;
        $this->recordLog('脚本运行时间：' . round($endTime - $startTime, 2) . 's', 'info');
        $this->recordLog("处理订单起止时间：{$startOrderAt} - {$endOrderAt}", 'info');
        $this->recordLog("脚本开始时间：{$startDay}， 脚本结束时间：{$endDay}", 'info');

        // 设置推送飞书
        $msg = "总计查询订单数量：{$orderCount}" . PHP_EOL;
        $msg .= "总计查询异步任务数量：{$backendTaskCount}" . PHP_EOL;
        $msg .= "总计处理订单label数量：{$orderLabelCount}" . PHP_EOL;
        $msg .= "总计处理异步任务label数量：{$backendTaskLabelCount}" . PHP_EOL . PHP_EOL;

        $msg .= "总计处理订单和异步任务数量：" . ($orderCount + $backendTaskCount) . PHP_EOL;
        $msg .= '总计处理label数量：' . ($orderLabelCount + $backendTaskLabelCount) . PHP_EOL . PHP_EOL;

        $msg .= '脚本运行时间：' . round($endTime - $startTime, 2) . 's' . PHP_EOL;
        $msg .= "处理订单起止时间：{$startOrderAt} - {$endOrderAt}" . PHP_EOL;
        $msg .= "脚本开始时间：{$startDay}， 脚本结束时间：{$endDay}" . PHP_EOL;
        Feishu::sendNotifyText($msg);
    }


    private function handleOrders(): array
    {
        $orderLabelCount = 0;
        $this->recordLog('开始处理订单内label', 'info');
        // 第一批清理 22年之前的订单
        $orders = OutboundOrder::query()
            ->where('created_at', '>=', $this->threeYearsAgeStartAt)
            ->where('created_at', '<=', $this->threeYearsAgeEndAt)
            ->where('state', OutboundOrder::STATE_FINISHED)
            ->withTrashed()
            ->select(['id', 'orderId', 'order_type', 'label_image_url', 'tracking_no', 'created_at']);

        $count = $orders->count();
        $this->recordLog('本次处理订单数：' . $count, 'info');

        $bar = $this->output->createProgressBar($count);

        // 每次 只取20个，尽可能将cpu 内存负载降到最低
        $orders->chunkById(20, function ($items) use ($bar, &$orderLabelCount) {
            $bar->advance(count($items));
            /** @var OutboundOrder $order */
            foreach ($items as $order) {
                // 如果不是一件代发，三方上传，三方直连，去箱子里面找label
                if (
                    in_array($order->order_type, [
                        OutboundOrder::TYPE_VC,
                        OutboundOrder::TYPE_TRANSFER
                    ])
                ) {
                    // 从箱子中找label
                    $boxes = $order->boxes;
                    if (!isset($boxes)) {  /** @phpstan-ignore-line */
                        continue;
                    }
                    foreach ($boxes as $box) {
                        $labelImageUrls = $this->auditsGetLabelData($box->id);
                        $labelImageUrls[] = $box->getRawOriginal('label_image_url');
                        $labelImageUrls = array_unique($labelImageUrls);
                        $labelImageUrls = array_filter($labelImageUrls);
                        if (count($labelImageUrls) <= 0) {
                            continue;
                        }

                        $orderLabelCount += count($labelImageUrls);
                        $doesNotExistCount = $this->handleLabelOss(
                            $order->id,
                            $order->orderId,
                            $box->id,
                            $labelImageUrls,
                            'box'
                        );
                        $orderLabelCount -= $doesNotExistCount;
                        unset($labelImageUrls);
                    }
                    unset($boxes);
                    continue;
                }
                // 开始处理其他订单
                // 去审计表中拿取历史 label记录
                if (!isset($order->label_image_url) && !isset($order->tracking_no)) {
                    continue;
                }
                $labelImageUrls = $this->auditsGetLabelData($order->id);
                // 当前label 也加进来。
                $labelImageUrls[] = $order->getRawOriginal('label_image_url');
                $labelImageUrls = array_unique($labelImageUrls);
                // 去除数组内的空值
                $labelImageUrls = array_filter($labelImageUrls);
                if (count($labelImageUrls) <= 0) {
                    continue;
                }

                $orderLabelCount += count($labelImageUrls);
                $doesNotExistCount = $this->handleLabelOss($order->id, $order->orderId, null, $labelImageUrls, 'order');
                $orderLabelCount -= $doesNotExistCount;

                unset($labelImageUrls);
            }
            // 短暂延迟，减少cpu占用
            usleep(100000); // 暂停0.1秒
            // 强制垃圾回收
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        });
        $bar->finish();
        echo PHP_EOL;
        $this->recordLog('订单内label 处理完毕', 'info');
        return [$count, $orderLabelCount];
    }

    private function handleBackendTask(): array
    {
        // 开始处理异步任务里面的label
        $this->recordLog('开始处理异步任务内label', 'info');
        $backendTaskLabelCount = 0;
        // 开始处理 异步任务里面存储的oss
        $backendTask = BackendTask::query()
            ->where('created_at', '>=', $this->threeYearsAgeStartAt)
            ->where('created_at', '<=', $this->threeYearsAgeEndAt)
            ->whereIn('type', ['admin_batch_outbound_order_print_labels', 'admin_bulk_outbound_order_get_labels'])
            ->withTrashed();

        $count = $backendTask->count();

        $this->recordLog('查询完毕，需要处理的异步任务数量为：' . $count, 'info');

        $bar = $this->output->createProgressBar($count);
        $backendTask->chunkById(20, function ($items) use ($bar, &$backendTaskLabelCount) {
            $bar->advance(count($items));
            /** @var BackendTask $task */
            foreach ($items as $task) {
                $params = $task->params;
                if (!isset($params)) {
                    continue;
                }
                if (empty($params['result']['pdf']['name'])) {
                    continue;
                }
                $ossUrl = 'pdf-merge/' . $params['result']['pdf']['name'];
                $backendTaskLabelCount++;
                $doesNotExistCount = $this->handleLabelOss($task->id, null, null, [$ossUrl], 'backend_task');
                $backendTaskLabelCount -= $doesNotExistCount;
            }
            // 短暂延迟，减少cpu占用
            usleep(100000); // 暂停0.1秒
            // 强制垃圾回收
            if (function_exists('gc_collect_cycles')) {
                gc_collect_cycles();
            }
        });
        $bar->finish();
        echo PHP_EOL;

        return [$count, $backendTaskLabelCount];
    }

    /**
     * 从审计表中获取历史label数据
     */
    private function auditsGetLabelData($dataId): array
    {
        if ($dataId >= 80000 && $dataId <= 90000) {
            return [];
        }
        $labelImageUrls = [];

        $items = DB::table($this->auditsTableName1)->where('auditable_id', $dataId)->select('new_values')->get();
        foreach ($items as $item) {
            $newValues = json_decode($item->new_values, true);
            // 查看是否有 label_image_url 的值
            if (isset($newValues['label_image_url'])) {
                $labelImageUrls[] = $newValues['label_image_url'];
            }
            unset($newValues);
        }
        // 订单是有可能跨年的，根据情况跨两个年份的审计表来查
        if (isset($this->auditsTableName2)) {
            $items = DB::table($this->auditsTableName2)->where('auditable_id', $dataId)->select('new_values')->get();
            foreach ($items as $item) {
                $newValues = json_decode($item->new_values, true);
                // 查看是否有 label_image_url 的值
                if (isset($newValues['label_image_url'])) {
                    $labelImageUrls[] = $newValues['label_image_url'];
                }
                unset($newValues);
            }
        }
        return array_unique($labelImageUrls);
    }


    /**
     * 开始处理label oss
     */
    private function handleLabelOss($id, $orderId, $boxId, $labelUrls, $dataType)
    {
        // 有些label 不存在，在oss内差不多，这些label数量应该排除在外
        $doesNotExistCount = 0;
        // 在此处处理label
        if (count($labelUrls) == 0) {
            $this->recordLog("类型：{$dataType}，订单：{$id}，订单编号：{$orderId}，箱号：{$boxId}，没有label", 'error');
            return $doesNotExistCount;
        }
        $insertData = [];
        foreach ($labelUrls as $labelUrl) {
            try {
                // 处理之前先去除一些域名相关
                $labelUrl = str_replace('http://cdn-assets.zipto.cn/', '', $labelUrl);
                $labelUrl = str_replace('https://cdn-assets.zipto.cn/', '', $labelUrl);
                $labelUrl = str_replace('http://cdn-assets.iannil.net/', '', $labelUrl);
                $result = $this->ossClient->doesObjectExist($this->ossBucket, $labelUrl);
                if (!$result) {
                    // 这里不存在的话，可能是后缀的问题，加上.pdf 在试下
                    $result = $this->ossClient->doesObjectExist($this->ossBucket, $labelUrl . '.pdf');
                    if (!$result) {
                        $this->recordLog("类型：{$dataType}，订单：{$id}，订单编号：{$orderId}，箱号：{$boxId}，label：{$labelUrl}，不存在", 'error');
                        $doesNotExistCount++;
                        continue;
                    }
                    $labelUrl .= '.pdf';
                }
            } catch (\Exception $e) {
                $this->recordLog("类型：{$dataType}，订单：{$id}，订单编号：{$orderId}，箱号：{$boxId}，label：{$labelUrl}，获取oss是否存在异常：" . $e->getMessage(), 'error');
                continue;
            }
            // 开始进行复制以及删除
            try {
                $deleteOssPath = $this->deletePrefix . $labelUrl;
                // 首先copy oss
                $this->ossClient->copyObject($this->ossBucket, $labelUrl, $this->ossBucket, $deleteOssPath);
                // 接下来删除 oss
                $this->ossClient->deleteObject($this->ossBucket, $labelUrl);
                // 记录日志，以及记录到数据库变动内。
                $this->recordLog("类型：{$dataType}，订单：{$id}，订单编号：{$orderId}，箱号：{$boxId}，label：{$labelUrl}，复制oss成功，删除oss成功，原本oss地址：{$labelUrl}，移动之后的地址：{$deleteOssPath}", 'info', false);
                // 往数据库中记录一份
                $insertData[] = [
                    'object_id' => $id,
                    'order_id' => $orderId,
                    'box_id' => $boxId,
                    'type' => $dataType,
                    'old_label_image_url' => $labelUrl,
                    'new_label_image_url' => $deleteOssPath,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            } catch (\Exception $e) {
                $this->recordLog("类型：{$dataType}，订单：{$id}，订单编号：{$orderId}，箱号：{$boxId}，label：{$labelUrl}，复制oss或者删除oss异常：" . $e->getMessage(), 'error');
                continue;
            }
        }

        MigrationLabelImageUrlLogs::insert($insertData);
        return $doesNotExistCount;
    }

    private function recordLog($message, $level, $isShowLine = true): void
    {
        if ($isShowLine) {
            if ($level == 'error') {
                $this->error($message);
            } elseif ($level == 'info') {
                $this->info($message);
            }
        }
        // 记录日志
        Helper::writeLog('oss-upload-images', $message);
    }
}
// @codingStandardsIgnoreEnd
