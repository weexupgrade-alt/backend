<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge;

use App\BulkCommodityDiscardRecord;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BulkCommodityDiscardRecordsAddContainerIdCommand extends Command
{
    protected $signature = 'ones:bulk-commodity-discard-records-add-containerId';

    protected $description = '大宗商品弃置记录，根据 container 字段存储的储位编号，把对应的储位id 更新到 container_id 字段';

    public function handle()
    {
        $nullContainerIdCountSql = "
            SELECT count(*) as totalcount from bulk_commodity_discard_records WHERE container_id IS NULL;
        ";
        $nullContainerIdCount = DB::selectOne($nullContainerIdCountSql);
        $this->handelMsg('before has nullContainerIdCount:' . $nullContainerIdCount->totalcount);

        DB::beginTransaction();
        try {
            DB::table('bulk_commodity_discard_records')
                ->select(['container'])
                ->groupBy('container')
                ->orderBy('container', 'asc')
                ->chunk(1000, function ($bulkContainerIds) {
                    /** @var BulkCommodityDiscardRecord $bulkContainerId */
                    foreach ($bulkContainerIds as $bulkContainerId) {
                        // 查询储位 id
                        $container = DB::table('v2_warehouses_storages')
                            ->where('data_type', 'bulk_commodity')
                            ->where('container_id', $bulkContainerId->container)
                            ->first();

                        if ($container) {
                            // container_id 为 储位 id
                            $updateCount = DB::update("
                                UPDATE bulk_commodity_discard_records
                                SET container_id = {$container->id}
                                WHERE container = '{$bulkContainerId->container}'
                            ");
                            $this->handelMsg($bulkContainerId->container . ' - updated:' . $updateCount . ' to ' . $container->id);
                        } else {
                            $this->handelMsg($bulkContainerId->container . ' - cant find container', 'error');
                        }
                    }
                });

            // 提交事务
            DB::commit();
        } catch (\Throwable $th) {
            // 回滚事务
            DB::rollBack();
            throw $th;
        }

        $nullContainerIdCount = DB::selectOne($nullContainerIdCountSql);
        $this->handelMsg('after has nullContainerIdCount:' . $nullContainerIdCount->totalcount);
        if (0 < $nullContainerIdCount->totalcount) {
            $this->handelMsg($nullContainerIdCount->totalcount . ' storages has no letter_container_id.', 'error');
            return;
        }

        $this->handelMsg('all bulk_commodity_discard_records has ontainer_id.');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-commodity-discard-records-add-containerId', $msg);
    }
}
