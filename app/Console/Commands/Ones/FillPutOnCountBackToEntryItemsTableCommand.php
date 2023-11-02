<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use Illuminate\Console\Command;

class FillPutOnCountBackToEntryItemsTableCommand extends Command
{
    protected $signature = 'fill:put-on-count-back-to-entry-items-table';

    protected $description = '把储位3.0上架后，通过走了【清点表】而上架的商品数量，回写到 warehouse_entry_box_items 表中';

    public function handle(): void
    {
        $this->info('开始执行');
        $takes = WarehouseEntriesStocktake::where([
            'status' => WarehouseEntriesStocktake::STATUS_FINISHED,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES
        ])->get();
        $this->info("查到有 {$takes->count()} 条清点数据");
        foreach ($takes as $take) {
            /** @var WarehouseEntry $entry */
            $entry = WarehouseEntry::find($take->source_id);
            $takeItems = $take->items;
            foreach ($takeItems as $takeItem) {
                foreach ($entry->items as $entryItem) {
                    if ($takeItem['commodity_id'] == $entryItem['commodity_id']) {
                        $entryItem->real_count += $takeItem['put_item_count'];
                        $entryItem->unqualified_count += $takeItem['unqualified_count'];
                        $this->info($takeItem['put_item_count']);
                        $this->info($takeItem['unqualified_count']);
                        $entryItem->save();
                        $log = "头程 {$entry->id} {$entry->entryId} 的商品 {$entryItem->commodity_id} 在清点明细 {$takeItem->id} 的上架数量已经回写";
                        Helper::writeLog('fill:put-on-count-back-to-entry-items-table', $log);
                        $this->info($log);
                        break;
                    }
                }
            }
        }
        $this->info('执行结束');
        $this->error('此脚本， 不能执行第二次');
    }
}
