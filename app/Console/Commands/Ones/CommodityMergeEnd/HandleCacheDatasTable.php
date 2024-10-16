<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HandleCacheDatasTable extends Command
{
    protected $signature = 'ones:commodity-merge-end:handle-cache-datas-table';

    protected $description = '产品最终合并结束之后，处理data_caches表，将所有数据设置为从新缓存';

    public function handle()
    {
        $this->info('开始修改data_caches表内数据，去除缓存');
        $updateSql = "
            UPDATE data_caches
            SET version = jsonb_set(
                version::jsonb,
                '{cached_commodities}', 
                'true',
                false
            )
            WHERE version->>'cached_commodities' IS NOT NULL;
        ";
        DB::update($updateSql);
        $this->info('批量修改完毕');
    }
}