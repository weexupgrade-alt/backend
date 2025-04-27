<?php

namespace App\Console\Commands\Manuals\CommodityMerge;

use App\Services\Business\CommodityMerge\CheckBuCommodityStatus;
use Illuminate\Console\Command;

class CheckBuCommodityStateCommand extends Command
{
    protected $signature = "manuals:commodity-merge:query-bu-commodity-state {--commodityId=}";

    protected $description = '查询在产品合并期间，有哪些业务阻塞产品合并';

    public function handle()
    {
        $commodityId = $this->option('commodityId');
        if (is_null($commodityId)) {
            throw new \Exception('产品ID为空');
        }

        $queryManager = new CheckBuCommodityStatus($commodityId);

        $queryManager->checkAll();
        $result = $queryManager->result;
        $log = $queryManager->log;
        print_r($log);
        die;
    }
}
