<?php

namespace App\Console\Commands\Ones;

use App\BulkWarehouseEntry;
use App\Helper;
use App\WarehouseEntry;
use Illuminate\Console\Command;

class DeleteWarehouseEntryBefore202306Command extends Command
{
    protected $signature = 'delete:warehouse-entry-before202306';

    protected $description = '创建时间早于23.6.30的小包/大宗头程订单，状态为 草稿/已确认/在途/已预约 的 都删除';

    public function handle(): void
    {
        $this->info("开始处理小包订单");
        // 生产环境，100多订单，可以一次读出
        $entries = WarehouseEntry::where('created_at', '<', '2023-06-30 23:59:59')
            ->whereIn('state', [
                WarehouseEntry::STATE_DRAFT,
                WarehouseEntry::STATE_CONFIRMED,
                WarehouseEntry::STATE_SHIPPING,
                WarehouseEntry::STATE_RESERVED,
            ])->get();
        foreach ($entries as $entry) {
            Helper::writeLog('delete-entry-before-202306', "开始删除小包订单 {$entry->id} {$entry->entryId}");
            $this->info("开始删除小包订单 {$entry->id} {$entry->entryId}");
            try {
                $entry->delete();
            } catch (\Exception $e) {
                Helper::writeLog('delete-entry-before-202306-error', "小包订单 {$entry->id} {$entry->entryId} 删除失败" . $e->getMessage());
                $this->error("小包订单 {$entry->id} {$entry->entryId} 删除失败" . $e->getMessage());
            }
        }
        $this->info("小包订单处理完成");
        $this->info("开始处理大宗订单");

        // 生产环境，1900+ 订单，可以一次读出
        $bulkEntries = BulkWarehouseEntry::where('created_at', '<', '2023-06-30 23:59:59')
            ->whereIn('state', [
                BulkWarehouseEntry::STATE_DRAFT,
                BulkWarehouseEntry::STATE_CONFIRMED,
                BulkWarehouseEntry::STATE_SHIPPING,
                BulkWarehouseEntry::STATE_RESERVED,
            ])->get();
        foreach ($bulkEntries as $entry) {
            Helper::writeLog('delete-entry-before-202306', "开始删除大宗订单 {$entry->id} {$entry->entryId}");
            $this->info("开始删除大宗订单 {$entry->id} {$entry->entryId}");
            try {
                $entry->delete();
            } catch (\Exception $e) {
                Helper::writeLog('delete-entry-before-202306-error', "大宗订单 {$entry->id} {$entry->entryId} 删除失败");
                $this->error("大宗订单 {$entry->id} {$entry->entryId} 删除失败");
            }
        }
    }
}
