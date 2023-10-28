<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use Cache;
use Illuminate\Console\Command;

class FillPutOnCountBackToEntryItemsTableCommand extends Command
{
    protected $signature = 'fill:put-on-count-back-to-entry-items-table';

    protected $description = '把储位3.0上架后，通过走了【清点表】而上架的商品数量，回写到 warehouse_entry_box_items 表中';

    public function handle(): void
    {
        // 避免运行第二遍
        if (Cache::get("fill:put-on-count-back-to-entry-items-table")) {
            $this->error('此脚本， 不能执行第二次');
            return;
        }

        // 保存所有的回写的头程 id
        $entryIds = [];
        $fillbackData = [];

        $this->info('开始执行');
        $takes = WarehouseEntriesStocktake::where([
            'status' => WarehouseEntriesStocktake::STATUS_FINISHED,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
        ])->get();
        $this->info("查到有 {$takes->count()} 条清点数据");
        foreach ($takes as $take) {
            /** @var WarehouseEntry $entry */
            $entry = WarehouseEntry::find($take->source_id);

            $entryIds[$entry->id] = $entry->id;

            $takeItems = $take->items;
            foreach ($takeItems as $takeItem) {
                foreach ($entry->items as $entryItem) {
                    if ($takeItem['commodity_id'] == $entryItem['commodity_id']) {
                        $key = "{$entry->id}-{$entryItem->commodity_id}";
                        if (!isset($fillbackData[$key])) {
                            $beforeData = $this->getTotalRealCountAndUnqualifiedCount($entry->items, $entryItem->commodity_id);
                            $fillbackData[$key] = [
                                'real_count' => $takeItem['put_item_count'],
                                'unqualified_count' => $takeItem['unqualified_count'],
                                'before_real_count' => $beforeData['real_count'],
                                'before_unqualified_count' => $beforeData['unqualified_count'],
                            ];
                        } else {
                            $fillbackData[$key]['real_count'] += $takeItem['put_item_count'];
                            $fillbackData[$key]['unqualified_count'] += $takeItem['unqualified_count'];
                        }

                        $entryItem->real_count += $takeItem['put_item_count'];
                        $entryItem->unqualified_count += $takeItem['unqualified_count'];
                        $this->info($takeItem['put_item_count']);
                        $this->info($takeItem['unqualified_count']);
                        $entryItem->save();
                        $log = "头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 在清点明细 {$takeItem->id} 的上架数量: {$takeItem['put_item_count']} 已经增加到了入库单items表了";
                        Helper::writeLog('fill-put-on-count-back-to-entry-items-table', $log);
                        $this->info($log);
                        break;
                    }
                }
            }
        }
        $this->info('执行结束');
        $this->error('此脚本， 不能执行第二次');
        Cache::forever("fill:put-on-count-back-to-entry-items-table", true);

        // 缓存下数据，一个月内都可以回看
        Cache::put("fill:put-on-count-back-to-entry-items-table:entryIds", $entryIds, 60 * 60 * 24 * 30);
        Cache::put("fill:put-on-count-back-to-entry-items-table:fillbackData", $fillbackData, 60 * 60 * 24 * 30);
        $this->info("开始校验回写结果");

        foreach ($entryIds as $entryId) {
            $entry = WarehouseEntry::find($entryId);
            foreach ($entry->items as $entryItem) {
                $key = "{$entry->id}-{$entryItem->commodity_id}";
                $currentData = $this->getTotalRealCountAndUnqualifiedCount($entry->items, $entryItem->commodity_id);
                if ($currentData['real_count'] != $fillbackData[$key]['before_real_count'] + $fillbackData[$key]['real_count']) {
                    $message = "头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 的上架数量校验失败,
                    当前数量: {$currentData['real_count']}, 应该是: {$fillbackData[$key]['before_real_count']} + {$fillbackData[$key]['real_count']}";
                    Helper::writeLog('fill-put-on-count-back-to-entry-items-table-error', $message);
                    $this->error($message);
                } else {
                    $this->info("头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 的上架数量校验成功");
                }
                if ($currentData['unqualified_count'] != $fillbackData[$key]['before_unqualified_count'] + $fillbackData[$key]['unqualified_count']) {
                    $message = "头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 不合格数量校验失败,
                    当前数量: {$currentData['unqualified_count']}, 应该是: {$fillbackData[$key]['before_unqualified_count']} + {$fillbackData[$key]['unqualified_count']}";
                    Helper::writeLog('fill-put-on-count-back-to-entry-items-table-error', $message);
                    $this->error($message);
                } else {
                    $this->info("头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 的不合格数量校验成功");
                }
                // 从出入库日志中，统计总的上架数量，和当前数量一致
                $inventoryCount = WarehouseInventoryLog::where('commodity_id', $entryItem->commodity_id)
                    ->where('remark', $entry->entryId)
                    ->get()->reduce(function ($count, $item) {
                        return $count + $item->add_quantity - $item->deduce_quantity;
                    }, 0);
                if ($inventoryCount != $currentData['real_count']) {
                    $message = "头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 的上架数量校验失败, 日志中上架数量: {$inventoryCount},
                    应该是: {$currentData['real_count']}";
                    Helper::writeLog('fill-put-on-count-back-to-entry-items-table-error', $message);
                    $this->error($message);
                }
            }
        }
    }

    public function getTotalRealCountAndUnqualifiedCount($items, $commodityId)
    {
        $realCount = 0;
        $unqualifiedCount = 0;
        foreach ($items as $item) {
            if ($item['commodity_id'] == $commodityId) {
                $realCount += $item['real_count'];
                $unqualifiedCount += $item['unqualified_count'];
            }
        }
//        dd($items->toArray(), $realCount, $unqualifiedCount);
        return [
            'real_count' => $realCount,
            'unqualified_count' => $unqualifiedCount
        ];
    }
}
