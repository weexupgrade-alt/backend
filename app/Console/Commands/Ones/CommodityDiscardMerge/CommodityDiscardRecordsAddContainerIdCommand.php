<?php

namespace App\Console\Commands\Ones\CommodityDiscardMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CommodityDiscardRecordsAddContainerIdCommand extends Command
{
    protected $signature = 'ones:commodity-discard-records-add-containerId';

    protected $description = '小包产品弃置记录，根据 container 字段存储的储位编号，把对应的储位id 更新到 container_id 字段';

    public function handle()
    {
        $nullContainerIdCountSql = "
            SELECT count(*) as totalcount from commodity_discard_records WHERE container_id IS NULL;
        ";
        $nullContainerIdCount = DB::selectOne($nullContainerIdCountSql);
        $this->handelMsg('before has nullContainerIdCount:' . $nullContainerIdCount->totalcount);

        DB::beginTransaction();
        try {
            DB::table('commodity_discard_records')
                ->select(['container'])
                ->groupBy('container')
                ->orderBy('container', 'asc')
                ->chunk(1000, function ($conccainerIds) {
                    /** @var CommodityDiscardRecord $containerId */
                    foreach ($conccainerIds as $containerId) {
                        // 取第一个储位编号
                        $firstContainerId = explode('-', explode(';', $containerId->container)[0])[1];

                        // 查询储位 id
                        $container = DB::table('v2_warehouses_storages')
                            ->where('data_type', 'commodity')
                            ->where('container_id', $firstContainerId)
                            ->first();

                        if ($container) {
                            // container_id 为 储位 id
                            $updateCount = DB::update("
                                UPDATE commodity_discard_records
                                SET container_id = {$container->id}
                                WHERE container = '{$containerId->container}'
                            ");
                            $this->handelMsg($containerId->container . ' - updated:' . $updateCount . ' to ' . $container->id);
                        } else {
                            $this->handelMsg($containerId->container . ' - cant find container', 'error');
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

        $this->handelMsg('all commodity_discard_records has ontainer_id.');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-discard-records-add-containerId', $msg);
    }
}
