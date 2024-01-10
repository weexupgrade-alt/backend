<?php

namespace App\Console\Commands\Ones\Temp;

use App\BulkWarehouseEntry;
use App\Services\Notify\Feishu;
use App\WarehouseEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TempHandleBulkWarehouseEntryCountData extends Command
{
    protected $signature = 'ones:temp:temp-handle-bulk-warehouse-entry-count-data';

    protected $description = '临时处理仓库入库单新增字段数据';

    public $chunkNum = 1000;

    public function handle(): void
    {
        $this->normal();
    }

    public function normal()
    {
        $this->line('开始处理大包入库单');
        // 处理大包入库单
        $bigDataCount = BulkWarehouseEntry::withTrashed()->count();

        $this->info('大包入库单总数：' . $bigDataCount);
        // 创建进度条
        $bar = $this->output->createProgressBar($bigDataCount);

        BulkWarehouseEntry::withTrashed()->chunkById($this->chunkNum, function ($bulkWarehouseEntryList) use ($bar) {
            foreach ($bulkWarehouseEntryList as $bulkWarehouseEntry) {
                $box_name = $bulkWarehouseEntry->getBoxInstances()->getTable();
                $item_name = $bulkWarehouseEntry->getBoxItemInstances()->getTable();

                try {
                    $counts = DB::table($box_name)
                        ->join($item_name, "{$box_name}.id", '=', "{$item_name}.box_id")
                        ->where("{$box_name}.entry_id", $bulkWarehouseEntry->id)
                        ->selectRaw("
                            SUM({$item_name}.count) as total_count,
                            SUM({$item_name}.real_count) as total_real_count,
                            SUM({$item_name}.mounted_count) as total_mounted_count
                        ")
                        ->first();

                    $bulkWarehouseEntry->item_count = $counts->total_count ?? 0;
                    $bulkWarehouseEntry->item_real_count = $counts->total_real_count ?? 0;
                    $bulkWarehouseEntry->item_mounted_count = $counts->total_mounted_count ?? 0;

                    $bulkWarehouseEntry->save();
                    $bar->advance();
                } catch (\Exception $e) {
                    $this->error('大包入库单id：' . $bulkWarehouseEntry->id . '处理失败，失败原因：' . $e->getMessage());
                    $bar->advance();
                }
            }
        });
        $bar->finish();
        echo PHP_EOL;
        $this->info('大包入库单处理完成');
    }
}
