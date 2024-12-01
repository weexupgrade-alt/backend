<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixOldInventoryLogCommodityId extends Command
{
    protected $signature = 'ones:fixtures:fix-old-inventory-log-commodity-id';

    protected $description = '修改出入库日志历史表，老的产品id没有根据产品合并进行替换的问题';

    public function handle()
    {
        $sql = <<<SQL
select distinct (log.commodity_id)
from v2_warehouse_inventory_log_histories as log
left join unique_commodities as uc on log.commodity_id = uc.id
where uc.id is null;
SQL;
        // 查找一下，
        $result = collect(DB::select($sql))->pluck('commodity_id');
        $bar = $this->output->createProgressBar($result->count());
        $bar->start();
        $result->each(function ($commodityId) use (&$bar) {
            $bar->advance(1);
            $commodity = DB::table('v2_commodities')->where('id', $commodityId)->first();
            // 首先来过一遍 是否全都是大宗产品，此次问题应该只存在于大宗

            // 其次看下应该是有 unique_commodity_id 的
            if (empty($commodity->unique_commodity_id)) {
                $this->warn("{$commodityId}，没有唯一产品id");
                return;
            }
//             需要修改为 唯一产品id
            $uniqueCommodityId = $commodity->unique_commodity_id;
//             开始处理出入库日志
            DB::table('v2_warehouse_inventory_log_histories')
                ->where('commodity_id', $commodityId)
                ->get()
                ->each(function ($log) use ($uniqueCommodityId) {
                    $oldCommodityId = $log->commodity_id;
                    $meta = !empty($log->meta) ? json_decode($log->meta, true) : [];
                    $meta['changelog'] = "修改前产品ID：{$oldCommodityId}，修改后产品ID：{$uniqueCommodityId}，修改时间：2024-10-29，修改原因：兼容产品合并产品ID变更";
                    $newMeta = json_encode($meta);
                    DB::table('v2_warehouse_inventory_log_histories')
                        ->where('id', $log->id)
                        ->update([
                            'commodity_id' => $uniqueCommodityId,
                            'meta' => $newMeta
                        ]);
                    Helper::writeLog('commodity-merge-end-command', "修复出入库日志仍然存在的老产品ID, 修改前产品ID：{$oldCommodityId}，修改后产品ID：{$uniqueCommodityId}，修改时间：2024-10-29");
                });
        });
        echo PHP_EOL;
        $bar->finish();
    }
}
