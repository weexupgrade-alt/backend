<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\BulkCommodity;
use Illuminate\Console\Command;

class ManualRepairMerge extends Command
{
    protected $signature = 'ones:commodity-merge:manual-repair-merge';

    protected $description = '手动处理剩余无法合并产品';

    public function handle()
    {
        // 对应SKU：SL-PM015-S；只有一个无法合并
        // 解决方案，重建大宗小包产品的合并关系，
        $bulkCommodity = BulkCommodity::query()->find(661499473213657088);
        $bulkCommodity->unique_commodity_id = '637535317947191296';
        $bulkCommodity->save();
    }
}
