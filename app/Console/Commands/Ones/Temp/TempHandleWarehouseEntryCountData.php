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
        $this->normal();
    }

    public function normal()
    {
        $this->line('开始处理小包入库单');
        // 首先处理小包入库单
        $minDataCount = WarehouseEntry::withTrashed()->count();
        $this->info('小包入库单总数：' . $minDataCount);
        $bar = $this->output->createProgressBar($minDataCount);

        // 处理小包入库单
        WarehouseEntry::withTrashed()->chunkById($this->chunkNum, function ($warehouseEntryList) use ($bar) {
            foreach ($warehouseEntryList as $warehouseEntry) {
                $box_name = $warehouseEntry->getBoxInstances()->getTable();
                $item_name = $warehouseEntry->getBoxItemInstances()->getTable();

                try {
                    $counts = DB::table($box_name)
                        ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                        ->where("{$box_name}.entry_id", $warehouseEntry->id)
                        ->selectRaw("
                            SUM({$item_name}.count) as total_count,
                            SUM({$item_name}.real_count) as total_real_count,
                            SUM({$item_name}.mounted_count) as total_mounted_count
                        ")
                        ->first();

                    $warehouseEntry->item_count = $counts->total_count ?? 0;
                    $warehouseEntry->item_real_count = $counts->total_real_count ?? 0;
                    $warehouseEntry->item_mounted_count = $counts->total_mounted_count ?? 0;

                    $warehouseEntry->save();
                    $bar->advance();
                } catch (\Exception $e) {
                    $this->error('小包入库单id：' . $warehouseEntry->id . '处理失败，失败原因：' . $e->getMessage());
                    $bar->advance();
                }
            }
        });
        $bar->finish();
        echo PHP_EOL;
        $this->info('小包入库单处理完成');
    }
}
