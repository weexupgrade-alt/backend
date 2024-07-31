<?php

namespace App\Console\Commands\Manuals\CommodityMerge;

use App\Services\CommodityMerge\CheckBuCommodityStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

class CheckBuCommodityStateCommand extends Command
{
    protected $signature = "manuals:commodity-merge:query-bu-commodity-state {--commodityId=} {--async=}";

    protected $description = '查询在产品合并期间，有哪些业务阻塞产品合并';

    public function handle()
    {
        $commodityId = $this->option('commodityId', null);
        $async = $this->option('async', 1);
        if (is_null($commodityId)) {
            throw new \Exception('产品ID为空');
        }

        $queryManager = new CheckBuCommodityStatus($commodityId);
        // 使用同步查询
        $queryManager->setAsync(boolval($async));

        $queryManager->checkAll();
        $result = $queryManager->result;
        $log = $queryManager->log;
        print_r($log);
        die;
    }
}
