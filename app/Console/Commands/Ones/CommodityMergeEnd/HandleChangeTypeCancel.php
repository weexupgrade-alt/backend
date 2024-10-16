<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd;

use App\Helper;
use App\Models\WarehouseStorageTask;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class HandleChangeTypeCancel extends Command
{
    protected $signature = 'ones:commodity-merge-end:handle-change-type-cancel';

    protected $description = '产品最终合并结束之后，将所有进行中的大小产品转换关闭';

    public function handle()
    {
        DB::transaction(function () {
            WarehouseStorageTask::query()
                ->whereIn('source_type', [
                    WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
                    WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE,
                ])
                ->whereIn('status', [
                    WarehouseStorageTask::STATUS_DRAFT,
                    WarehouseStorageTask::STATUS_STARTING,
                ])
                ->get()
                ->each(function ($item) {
                    Helper::writeLog('change-type-cancel-log', "任务id：{$item->id}，开始取消，产品id：{$item->commodity_id}");
                    $item->status = 'rejected';
                    $item->save();
                });
        });
    }
}