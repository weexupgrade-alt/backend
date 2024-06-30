<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BulkWarehouseStorageMapingNumberContainerIdCommand extends Command
{
    protected $signature = 'ones:bulk-warehouse-storage-maping-number-containerId';

    protected $description = '大宗储位使用数字储位编号，并保留原来的字母前缀储位编号，如果要回滚，再执行一次脚本就可以，因为逻辑是完全一致的。';

    public function handle()
    {
        // 对储位编号进行对调处理：对调 letter_container_id 和 container_id
        DB::beginTransaction();
        try {
            // 创建临时表
            $this->handelMsg('start create tmp_v2_warehouses_storages');
            DB::statement("CREATE TEMP TABLE tmp_v2_warehouses_storages (LIKE v2_warehouses_storages INCLUDING ALL);");
            $this->handelMsg('tmp_v2_warehouses_storages created');

            // 复制数据到历史表
            $this->handelMsg('copy data to tmp_v2_warehouses_storages');
            DB::statement("
                INSERT INTO tmp_v2_warehouses_storages
                SELECT * FROM v2_warehouses_storages;
            ");
            $this->handelMsg('copied data to tmp_v2_warehouses_storages');

            // 对调字段
            $this->handelMsg('swapping container_id and letter_container_id');
            $updatedCount = DB::update("
                UPDATE v2_warehouses_storages
                SET container_id = tmp_v2_warehouses_storages.letter_container_id,
                    letter_container_id = tmp_v2_warehouses_storages.container_id
                FROM tmp_v2_warehouses_storages
                WHERE v2_warehouses_storages.container_id = tmp_v2_warehouses_storages.container_id
                AND v2_warehouses_storages.data_type = 'bulk_commodity';
            ");
            $this->handelMsg('swapped container_id and letter_container_id, updated count:' . $updatedCount);

            // 删除临时表
            $this->handelMsg('drop tmp_v2_warehouses_storages');
            DB::statement("DROP TABLE tmp_v2_warehouses_storages;");
            $this->handelMsg('droped tmp_v2_warehouses_storages');

            // 提交事务
            DB::commit();
        } catch (\Throwable $th) {
            // 回滚事务
            DB::rollBack();
            throw $th;
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-warehouse-storage-maping-number-containerId', $msg);
    }
}
