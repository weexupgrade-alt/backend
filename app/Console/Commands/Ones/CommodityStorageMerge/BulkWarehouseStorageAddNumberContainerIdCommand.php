<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge;

use App\BulkWarehouseStorage;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BulkWarehouseStorageAddNumberContainerIdCommand extends Command
{
    protected $signature = 'ones:bulk-warehouse-storage-add-number-containerId {--rollback=0}';

    protected $description = '大宗储位给 letter_container_id 添加数字编号，方便后期对调映射';

    public function handle()
    {
        $rollback = (bool)$this->option('rollback');


        $nullLetterContainerIdCountSql = "
            SELECT count(*) as totalcount from v2_warehouses_storages WHERE data_type = 'bulk_commodity' and letter_container_id IS NULL;
        ";
        $nullLetterContainerIdCount = DB::selectOne($nullLetterContainerIdCountSql);
        $this->handelMsg('before has nullLetterContainerIdCount:' . $nullLetterContainerIdCount->totalcount);

        if ($rollback) {
            DB::statement("
                UPDATE v2_warehouses_storages
                SET letter_container_id = null
                WHERE data_type = 'bulk_commodity'
            ");

            $nullLetterContainerIdCount = DB::selectOne($nullLetterContainerIdCountSql);
            $this->handelMsg('after rollback has nullLetterContainerIdCount:' . $nullLetterContainerIdCount->totalcount);
            return;
        }

        // 起始储位编号
        $startContainerId = 100000;
        if (0 < $nullLetterContainerIdCount->totalcount) {
            // 生成数字储位编号暂时存储到新增的 letter_container_id/字母前缀储位编号
            // 按 container_id group by 查询所有的储位
            DB::table('v2_warehouses_storages')
                ->where('data_type', 'bulk_commodity')
                ->select(['container_id', 'type'])
                ->groupBy('container_id', 'type')
                ->orderBy('type', 'asc')
                ->orderBy('container_id', 'asc')
                ->chunk(1000, function ($bulkContainerIds) use (&$startContainerId) {
                    /** @var BulkWarehouseStorage $bulkContainerId */
                    foreach ($bulkContainerIds as $bulkContainerId) {
                        // 更新储位编号为 bulkContainerId 的储位的 letter_container_id 为数字编号
                        $updateCount = DB::update("
                            UPDATE v2_warehouses_storages
                            SET letter_container_id = {$startContainerId}
                            WHERE container_id = '{$bulkContainerId->container_id}'
                            AND data_type = 'bulk_commodity'
                        ");
                        $this->handelMsg($bulkContainerId->container_id . ' - updated:' . $updateCount . ' to ' . $startContainerId);
                        $startContainerId++;
                    }
                });
        }

        // 检查是否还有 letter_container_id 为 null 的记录，没有则进行对调处理
        $nullLetterContainerIdCount = DB::selectOne($nullLetterContainerIdCountSql);
        $this->handelMsg('after add has nullLetterContainerIdCount:' . $nullLetterContainerIdCount->totalcount);
        if (0 < $nullLetterContainerIdCount->totalcount) {
            $this->handelMsg($nullLetterContainerIdCount->totalcount . ' storages has no letter_container_id.', 'error');
            return;
        }

        $this->handelMsg('all storages has letter_container_id.');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-storage-add-number-containerId', $msg);
    }
}
