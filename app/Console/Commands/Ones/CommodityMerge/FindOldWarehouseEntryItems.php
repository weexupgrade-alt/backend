<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\BulkWarehouseEntry;
use App\CommodityPlan;
use App\Helper;
use App\WarehouseEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class FindOldWarehouseEntryItems extends Command
{
    protected $signature = 'ones:commodity-merge:find-old-warehouse-entry-items';

    protected $description = '查找2024年之前的头程订单，找到上架产品小于计划产品数量80%的产品';

    public function handle()
    {
//        $startTime = microtime(true);
//        // 查看下现在产品合并计划数量
        $whiteData = Helper::readCsv(config_path('commoditymerge/whiteData.csv'));
        $whiteData = collect($whiteData);
        $whiteData = $whiteData->map(function ($item) {
            $item['commodity_id'] = str_replace("\t", '', $item['commodity_id']);
            return $item;
        });
//        $abc = $whiteData->reduce(function ($carry, $item) {
//            $key = $item['entry'] . '_' . $item['commodity_id']; // 构建复合键
//            $carry[$key] = $item; // 将数据存入一维数组
//            return $carry;
//        }, []);
//
//        $endTime = microtime(true);
//
//        $this->info('耗费时间：' . ($endTime - $startTime));
//        die;
////        print_r($ware);die;
////
        $fromCommodityIds = $whiteData->pluck('commodity_id')->unique()->toArray();
        $fromCommodityIds = array_values($fromCommodityIds);
//
        $planCount = CommodityPlan::query()
            ->whereIn('from_commodity_id', $fromCommodityIds)
            ->whereIn('state', [CommodityPlan::STATE_DRAFT, CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])
//            ->count();
            ->limit(10)
            ->get()
//            ->groupBy('to_commodity_id');
            ->pluck('id')
            ->toArray();

        print_r($planCount);
        echo PHP_EOL;
        die;
        // 查找所有用户
        $users = DB::table('users')->get()->keyBy('id');

        $query = WarehouseEntry::query()
            ->with(['items.commodity'])
            ->where('created_at', '<=', '2024-03-01 00:00:00');

        $count = $query->count();
        $bar = $this->output->createProgressBar($count);
        $result = [];

        $query->chunkById(2000, function ($entryList) use (&$bar, &$result) {
            foreach ($entryList as $entry) {
                $bar->advance();

                foreach ($entry->items as $item) {
                    if ($item->real_count < ($item->count * 0.8)) {
                        // 计划数量和上架数量不一致，这种情况也记录下来
                        $result[] = [
                            'user_id' => $entry->user_id,
                            'commodityId' => $item->commodity_id,
                            'SKU' => $item->commodity->SKU,
                            'barCode' => $item->commodity->barCode,
                            'count' => $item->count,
                            'real_count' => $item->real_count,
                            'entryId' => $entry->entryId,
                            'state' => $entry->state,
                            'createdAt' => $entry->created_at,
                        ];
                    }
                }
            }
        });
        $bar->finish();
        echo PHP_EOL;

        $query = BulkWarehouseEntry::query()
            ->with(['items.commodity'])
            ->where('created_at', '<=', '2024-03-01 00:00:00');

        $count = $query->count();
        $bar = $this->output->createProgressBar($count);
        $result2 = [];

        $query->chunkById(2000, function ($entryList) use (&$bar, &$result2) {
            foreach ($entryList as $entry) {
                $bar->advance();

                foreach ($entry->items as $item) {
                    if ($item->mounted_count < ($item->count * 0.8)) {
                        // 计划数量和上架数量不一致，这种情况也记录下来
                        $result2[] = [
                            'user_id' => $entry->user_id,
                            'commodityId' => $item->commodity_id,
                            'SKU' => $item->commodity->SKU,
                            'barCode' => $item->commodity->barCode,
                            'count' => $item->count,
                            'real_count' => $item->mounted_count,
                            'entryId' => $entry->entryId,
                            'state' => $entry->state,
                            'createdAt' => $entry->created_at,
                        ];
                    }
                }
            }
        });
        $bar->finish();
        echo PHP_EOL;

        $this->info("小包总计数量：" . count($result));
        echo PHP_EOL;
        $this->info("大宗总计数量：" . count($result2));
        echo PHP_EOL;
        $this->info('开始整理下载文件');
        $header = "entry,state,user_id,user_state,commodity_id,SKU,barCode,count,real_count,create_at," . PHP_EOL;
        $data = "";
        foreach ($result as $item) {
            $data .= $item['entryId'] . "," . $item['state'] . "," . $item['user_id'] . ',' . $users[$item['user_id']]->state . ',' . $item['commodityId'] . "\t," . $item['SKU'] . "," . $item['barCode'] . "\t," . $item['count'] . ',' . $item['real_count'] . ',' . $item['createdAt'] . PHP_EOL;
        }
        foreach ($result2 as $item2) {
            $data .= $item2['entryId'] . "," . $item2['state'] . "," . $item2['user_id'] . ',' . $users[$item2['user_id']]->state . ',' . $item2['commodityId'] . "\t," . $item2['SKU'] . "," . $item2['barCode'] . "\t," . $item2['count'] . ',' . $item2['real_count'] . ',' . $item2['createdAt'] . PHP_EOL;
        }

        file_put_contents(storage_path('whiteData.csv'), $header . $data);
        $this->info('文件整理完成');
    }
}
