<?php

namespace App\Jobs\CommodityMerge;

use App\Services\CommodityMerge\BaseData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;
use Throwable;

class QueryBuCommodityJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $modelName;
    public $publishKey;
    public $commodityId;

    public function __construct($modelName, $publishKey, $commodityId)
    {
        $this->modelName = $modelName;
        $this->publishKey = $publishKey;
        $this->commodityId = $commodityId;
    }

    public function handle()
    {
        try {
            $result = BaseData::baseModelQuery($this->commodityId)[$this->modelName]['func']();
            Redis::publish($this->publishKey, json_encode([
                'state' => 'ok',
                'modelName' => $this->modelName,
                'result' => $result,
            ]));
        } catch (\Throwable $e) {
            // 查询失败，通知接收端此处查询失败，同步查询失败个例
            Redis::publish($this->publishKey, json_encode([
                'state' => 'one_error',
                'modelName' => $this->modelName,
                'result' => null,
            ]));
        }
    }

    public function failed(Throwable $exception)
    {
        // 队列执行失败，通知接收端此处查询失败，同步查询失败个例
        Redis::publish($this->publishKey, json_encode([
            'state' => 'one_error',
            'model' => $this->modelName,
            'result' => null,
        ]));
    }
}