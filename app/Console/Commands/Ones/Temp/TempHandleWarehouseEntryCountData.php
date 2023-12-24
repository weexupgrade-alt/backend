<?php

namespace App\Console\Commands\Ones\Temp;

use App\BulkWarehouseEntry;
use App\WarehouseEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TempHandleWarehouseEntryCountData extends Command
{
    protected $signature = 'ones:temp:temp-handle-warehouse-entry-count-data';

    protected $description = '临时处理仓库入库单新增字段数据';

    public $chunkNum = 1000;

    public function handle(): void
    {
        $this->line('开始处理小包入库单');
        // 首先处理小包入库单
        $minDataCount = WarehouseEntry::withTrashed()->count();
        $this->info('小包入库单总数：' . $minDataCount);
        $bar = $this->output->createProgressBar($minDataCount);

        WarehouseEntry::withTrashed()->chunkById($this->chunkNum, function ($warehouseEntryList) use ($bar) {
            foreach ($warehouseEntryList as $warehouseEntry) {
                $box_name = $warehouseEntry->getBoxInstances()->getTable();
                $item_name = $warehouseEntry->getBoxItemInstances()->getTable();

                $count = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $warehouseEntry->id)
                    ->sum("{$item_name}.count");
                $warehouseEntry->item_count = $count ?? 0;

                $real = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $warehouseEntry->id)
                    ->sum("{$item_name}.real_count");
                $warehouseEntry->item_real_count = $real ?? 0;

                $mounted_count = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $warehouseEntry->id)
                    ->sum("{$item_name}.mounted_count");
                $warehouseEntry->item_mounted_count = $mounted_count ?? 0;

                $warehouseEntry->save();
                $bar->advance();
            }
        });

        $bar->finish();
        echo PHP_EOL;
        $this->info('小包入库单处理完成');

        $this->info('--------------------------------------');
        $this->line('开始处理大包入库单');
        // 处理大包入库单
        $bigDataCount = BulkWarehouseEntry::withTrashed()->count();
        $this->info('大包入库单总数：' . $bigDataCount);
        $bar = $this->output->createProgressBar($bigDataCount);

        BulkWarehouseEntry::withTrashed()->chunkById($this->chunkNum, function ($bulkWarehouseEntryList) use ($bar) {
            foreach ($bulkWarehouseEntryList as $bulkWarehouseEntry) {
                $box_name = $bulkWarehouseEntry->getBoxInstances()->getTable();
                $item_name = $bulkWarehouseEntry->getBoxItemInstances()->getTable();

                $count = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $bulkWarehouseEntry->id)
                    ->sum("{$item_name}.count");
                $bulkWarehouseEntry->item_count = $count ?? 0;

                $real = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $bulkWarehouseEntry->id)
                    ->sum("{$item_name}.real_count");
                $bulkWarehouseEntry->item_real_count = $real ?? 0;

                $mounted_count = DB::table($box_name)
                    ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                    ->where("{$box_name}.entry_id", $bulkWarehouseEntry->id)
                    ->sum("{$item_name}.mounted_count");
                $bulkWarehouseEntry->item_mounted_count = $mounted_count ?? 0;

                $bulkWarehouseEntry->save();
                $bar->advance();
            }
        });
        $bar->finish();
        echo PHP_EOL;
        $this->info('大包入库单处理完成');
    }
}
