<?php

namespace App\Console\Commands;

use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class CommodityBatchCorrect extends Command
{
    //小包批次校正
    protected $signature = 'commodity_batch_correct {--save=0}';

    protected $description = '以备份表 warehouses_storage_commodities_5 为蓝本，更新当前表';

    public function handle()
    {
        $save = $this->option('save') == 1;
        WarehousesStorageCommodity::chunkById(100, function ($batches) use ($save) {
            foreach ($batches as $batch) {
                $new = \DB::connection('pg_restore')->table('warehouses_storage_commodities_5')->where('id',$batch->id)->first();
                if (!$new) {
                    dd($batch);
                    continue;
                }
                if ($save){
                    \App\Helper::writeLog("commodity_batch_correct", json_encode($batch->toArray()) . ' => ' . json_encode($new));
                    $batch->count = $new->count;
                    $batch->mounted_count = $new->mounted_count;
                    $batch->released_at = $new->released_at;
                    $batch->remark = $new->inventory_remark;
                    $batch->deleted_at = $new->deleted_at;
                    $batch->save();
                }
            }
        });
    }
}
