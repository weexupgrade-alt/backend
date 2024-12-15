<?php

namespace App\Jobs\CommodityMerge;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;
use Throwable;

class QueryBuCommodityBatchJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $modelList;
    public $publishKey;
    public $commodityId;

    public function __construct($modelList, $publishKey, $commodityId)
    {
        $this->modelList = $modelList;
        $this->publishKey = $publishKey;
        $this->commodityId = $commodityId;
    }

    public function handle()
    {
        // 分发一下查询任务
        foreach ($this->modelList as $modelName) {
            QueryBuCommodityJob::dispatch($modelName, $this->publishKey, $this->commodityId)->onQueue('commodity_merge');
        }
    }

    public function failed(Throwable $exception)
    {
        // 队列执行失败，通知接收端此处查询失败，同步查询失败个例
        Redis::publish($this->publishKey, json_encode([
            'state' => 'all_error',
        ]));
    }
}
