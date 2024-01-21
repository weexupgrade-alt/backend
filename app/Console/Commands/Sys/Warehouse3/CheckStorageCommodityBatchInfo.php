<?php

namespace App\Console\Commands\Sys\Warehouse3;

use App\Services\Notify\Feishu;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class CheckStorageCommodityBatchInfo extends Command
{
    protected $signature = 'manuals:warehouse3:check-storage-commodity-batch-info {--sendType=print}';

    protected $description = '储位3.0相关检测脚本，检测有商品的储位表里面最老批次id和时间是否正确';

    public $chunkNum = 1000;

    public function handle()
    {
        $this->info('开始进行检查');
        $log = [];
        $sendType = $this->option('sendType');

        WarehousesStorage::query()
            ->whereNotNull('commodity_id')
            ->chunkById($this->chunkNum, function ($rows) use (&$log) {
                foreach ($rows as $row) {
                    if (empty($row->take_batch_id) || empty($row->take_batch_time)) {
                        $msg = "储位ID：" . $row->id . '；储位中存储的最早批次id 和 批次时间为空，请排查';
                        $this->error($msg);
                        $log[] = $msg;
                        continue;
                    }
                    // 去查询最早的批次，查看时间能否对的上
                    $batch = WarehousesStorageCommodity::query()
                        ->where('container_id', $row->container_id)
                        ->where('warehouse_id', $row->warehouse_id)
                        ->where('mounted_count', '>', 0)
                        ->orderBy('put_on_at', 'asc')
                        ->first();

                    if (empty($batch)) {
                        $msg = '储位ID：' . $row->id . '；查询不到最早的批次信息，请排查';
                        $this->error($msg);
                        $log[] = $msg;
                        continue;
                    }

                    if ($row->take_batch_id != $batch->id) {
                        $msg = '储位ID：' . $row->id . '；最早批次id为：' . $batch->id . '，储位存储最早批次id为：' . $row->take_batch_id . '；对应不上请排查';
                        $this->error($msg);
                        $log[] = $msg;
                        continue;
                    }

                    if ($row->take_batch_time != $batch->put_on_at) {
                        $msg = '储位ID：' . $row->id . '；最早批次时间为：' . $batch->put_on_at . '，储位存储最早批次时间为：' . $row->take_batch_time . '；对应不上请排查';
                        $this->error($msg);
                        $log[] = $msg;
                        continue;
                    }
                }
            });

        if ($sendType == 'feiShu') {
            // 推送飞书
            if (count($log) > 0) {
                $msg = implode("\n", $log);
                $title = "检测到储位最早批次数据有问题，请及时处理：" . "\n";
                $title .= "---------------------------" . "\n";
                $msg = $title . $msg;
                Feishu::sendNotifyText($msg, Feishu::LEVEL_WARN, [
                    Feishu::TAG_STORAGE
                ]);
            }
        }
    }
}
