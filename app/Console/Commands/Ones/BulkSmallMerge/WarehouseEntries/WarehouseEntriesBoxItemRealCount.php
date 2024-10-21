<?php

namespace App\Console\Commands\Ones\BulkSmallMerge\WarehouseEntries;

use App\WarehouseEntryBoxItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class WarehouseEntriesBoxItemRealCount extends Command
{
    protected $signature = 'ones:bulk-small-merge:warehouse-entries-box-item-real-count';

    protected $description = '大宗小包合并：头程箱子物品表字段real_count和mounted_count统一';

    public function handle()
    {
        //头程箱子物品表字段real_count和mounted_count统一成有值。后续可直接去掉mounted_count字段
        //由于大宗产品历史上有部分数据只更新了mounted_count字段，导致real_count字段为0，需要更新成mounted_count字段的值。
        $this->info('开始处理');
        // 处理大宗箱子物品表real_count为0的数据。更新成等于mounted_count字段
        $query = WarehouseEntryBoxItem::query()->where("data_type", "bulk_commodity")
            ->where("mounted_count", '>', 0)
            ->where('real_count', 0);
        $count = $query->count();
        $this->info('bulk_commodity总数：' . $count);
        $query->update(['real_count' => DB::raw('mounted_count')]);
        //再检查一次是否还存在未更新的数据
        $count = $query->count();
        $this->info('bulk_commodity更新后总数：' . $count);

        //由于小包产品历史上数据只更新了real_count字段。所有mounted_count字段为0，需要更新成real_count字段的值。
        // 处理小包箱子物品表mounted_count为0的数据。更新成等于real_count字段
        $query = WarehouseEntryBoxItem::query()->where("data_type", "commodity")
            ->where("real_count", '>', 0)
            ->where('mounted_count', 0);
        $count = $query->count();
        $this->info('commodity总数：' . $count);
        $query->update(['mounted_count' => DB::raw('real_count')]);
        //再检查一次是否还存在未更新的数据
        $count = $query->count();
        $this->info('commodity更新后总数：' . $count);
        $this->info('全部修改成功！');
    }
}
