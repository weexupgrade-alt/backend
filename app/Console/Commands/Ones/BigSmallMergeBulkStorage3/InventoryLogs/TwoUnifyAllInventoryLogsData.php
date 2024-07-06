<?php

namespace App\Console\Commands\Ones\BigSmallMergeBulkStorage3\InventoryLogs;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class TwoUnifyAllInventoryLogsData extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:big-small-merge-three-stage:two-unify-all-inventory-logs-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '大宗储位3.0出入库日志字段统一，对字段进行数据处理';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        // 生产环境时会进行确认询问
        if (!$this->confirmToProceed()) {
            return;
        }
        $warehouseInventoryLogsTable = 'v2_warehouse_inventory_logs';
        $warehouseInventoryLogHistoriesTable = 'v2_warehouse_inventory_log_histories';

        $allStartTime = microtime(true);
        DB::beginTransaction();
        try {
            $newStartTime = microtime(true);
            // 解除超时限制
            DB::statement("set statement_timeout=0;");

            //v2_warehouse_inventory_logs 表更新container和container_id字段
            $newStartTime = microtime(true);
            $updates = $this->updateContainerData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' UpdateContainerData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " UpdateContainerData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " UpdateContainerData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $retUpdates = $this->updateContainerIdData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' UpdateContainerIdData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            $updates = $retUpdates[0];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " UpdateContainerIdData container_id=储位ID 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " UpdateContainerIdData container_id=储位ID 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $updates = $retUpdates[1];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " UpdateContainerIdData 非数字container_id=‘’ 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " UpdateContainerIdData 非数字container_id=‘’ 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_log_histories 表更新container和container_id字段
            $updates = $this->updateContainerData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' UpdateContainerData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " UpdateContainerData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " UpdateContainerData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $retUpdates = $this->updateContainerIdData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' UpdateContainerIdData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            $updates = $retUpdates[0];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " UpdateContainerIdData container_id=储位ID 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " UpdateContainerIdData container_id=储位ID 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $updates = $retUpdates[1];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " UpdateContainerIdData 非数字container_id=‘’ 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " UpdateContainerIdData 非数字container_id=‘’ 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_logs 表更新remark字段
            $retUpdates = $this->updateRemarkData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' updateRemarkData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            $updates = $retUpdates[0];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " updateRemarkData order_no 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " updateRemarkData order_no 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $updates = $retUpdates[1];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " updateRemarkData entry_no 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " updateRemarkData entry_no 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_log_histories 表更新remark字段
            $retUpdates = $this->updateRemarkData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' updateRemarkData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            $updates = $retUpdates[0];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " updateRemarkData order_no 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " updateRemarkData order_no 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }
            $updates = $retUpdates[1];
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " updateRemarkData entry_no 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " updateRemarkData entry_no 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_logs 表更新storage_area 字段
            $updates = $this->updateStorageAreaData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' updateStorageAreaData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " updateStorageAreaData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " updateStorageAreaData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_log_histories 表更新storage_area 字段
            $updates = $this->updateStorageAreaData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' updateStorageAreaData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " updateStorageAreaData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " updateStorageAreaData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }


            //v2_warehouse_inventory_logs 表更新event 字段
            $updates = $this->updateEventData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' updateEventData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " updateEventData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " updateEventData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_log_histories 表更新event 字段
            $updates = $this->updateEventData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' updateEventData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " updateEventData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " updateEventData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_logs 表更新event=bulk-scattered-change 变更成 bulk-commodity-storage-change
            $updates = $this->updateBulkScatteredChangeEventData($warehouseInventoryLogsTable);
            $this->info($warehouseInventoryLogsTable . ' updateBulkScatteredChangeEventData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogsTable . " updateBulkScatteredChangeEventData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogsTable . " updateBulkScatteredChangeEventData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }

            //v2_warehouse_inventory_log_histories 表更新event=bulk-scattered-change 变更成 bulk-commodity-storage-change
            $updates = $this->updateBulkScatteredChangeEventData($warehouseInventoryLogHistoriesTable);
            $this->info($warehouseInventoryLogHistoriesTable . ' updateBulkScatteredChangeEventData 执行时间:' . number_format((microtime(true) - $newStartTime) * 1000, 2) . 'ms');
            $newStartTime = microtime(true);
            if ($updates[0]->totalcount == $updates[1]->totalcount) {
                $this->info($warehouseInventoryLogHistoriesTable . " updateBulkScatteredChangeEventData 处理成功 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
            } else {
                if ($updates[0]->totalcount > 0) {
                    $this->error($warehouseInventoryLogHistoriesTable . " updateBulkScatteredChangeEventData 处理失败 before:" . $updates[0]->totalcount . ' - after:' . $updates[1]->totalcount);
                }
            }


            DB::commit();

            $this->info('总执行时间:' . number_format((microtime(true) - $allStartTime) * 1000, 2) . 'ms');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('something error:' . $th->getTraceAsString(), 'error');
        }
    }


    /**
     * container改为储位编号
     * 小包历史数据处理
     * @param $table
     * @return array
     */
    public function updateContainerData($table)
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and container is null and container_id is not null;
            ");
        $sql = "update {$table} set container = container_id where data_type='commodity' and container is null and container_id is not null;";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type='commodity' and container is not null and container_id is not null;
            ");
        return [$oldCount, $v2Count];
    }

    /**
     * container_id 统一为储位ID
     * 小包历史数据处理
     * @param $table
     * @return array
     */
    public function updateContainerIdData($table)
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and container ~ '^[0-9\.]+$';
            ");
        //数字类型关联进行更新
        $sql = "update {$table} as a set container_id = s.id
from v2_warehouses_storages as s where a.warehouse_id=s.warehouse_id and a.storage_area=s.storage_area and a.container=s.container_id and a.data_type='commodity' and a.container ~ '^[0-9\.]+$'";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and container_id ~ '^[0-9\.]+$';
            ");
        $one = [$oldCount, $v2Count];

        //非数字类型的直接更换成空值
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and container !~ '^[0-9\.]+$';
            ");
        $sql = "update {$table} as a set container_id = '' where data_type='commodity' and container !~ '^[0-9\.]+$'";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and container !~ '^[0-9\.]+$' AND container_id = '';
            ");
        $two = [$oldCount, $v2Count];
        return [$one, $two];
    }

    /**
     * 以前前端的处理规则：
     * "<b>备注：</b><% if (data.order_no) { %><b>订单号：</b><%- data.order_no %><% } %><% if (data.entry_no) { %><b>头程号：</b><%- data.entry_no %><% } %>  <% if (data.container) { %><b>储位：</b><%- data.container %><% } %>",
     * 大宗历史数据处理按规则更新到备注字段
     * @param $table
     * @return array
     */
    public function updateRemarkData($table)
    {
        //订单号备注处理
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='bulk-commodity' and remark is null and order_no is not null;
            ");
        $sql = "update {$table} set remark = concat('订单号：',order_no)  where data_type='bulk_commodity' and remark is null and order_no is not null;";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type = 'bulk_commodity' and remark is not null and order_no is not null;
            ");
        $orderNo = [$oldCount, $v2Count];

        //头程号备注处理
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='bulk_commodity' and remark is null and entry_no is not null;
            ");
        $sql2 = "update {$table} set remark =concat('头程号：',entry_no)  where data_type='bulk_commodity' and remark is null and entry_no is not null;";
        DB::statement($sql2);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type = 'bulk_commodity' and remark is not null and entry_no is not null;
            ");
        $entryNo = [$oldCount, $v2Count];
        return [$orderNo, $entryNo];
    }

    /**
     * 大宗历史数据全部为密集区
     * @param $table
     * @return array
     */
    public function updateStorageAreaData($table)
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='bulk_commodity' and storage_area is null;
            ");
        $sql = "update {$table} set storage_area='stack' where data_type='bulk_commodity' and storage_area is null;";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type = 'bulk_commodity' and storage_area is not null;
            ");
        return [$oldCount, $v2Count];
    }

    /**
     * 小包历史数据处理
     * @param $table
     * @return array
     */
    public function updateEventData($table)
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='commodity' and event is null;
            ");
        $sql = "update {$table} set event='commodity-storage-change' where data_type='commodity' and event is null;";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type = 'commodity' and event is not null;
            ");
        return [$oldCount, $v2Count];
    }

    /**
     * 大宗的历史数据处理 event=bulk-scattered-change 变更成 bulk-commodity-storage-change
     * @param $table
     * @return array
     */
    public function updateBulkScatteredChangeEventData($table)
    {
        $oldCount = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} where data_type='bulk_commodity' and event in('bulk-scattered-change','bulk-commodity-storage-change');
            ");
        $sql = "update {$table} set event='bulk-commodity-storage-change' where data_type='bulk_commodity' and event='bulk-scattered-change';";
        DB::statement($sql);
        $v2Count = DB::selectOne("
                SELECT COUNT(*) AS totalcount FROM {$table} WHERE data_type = 'bulk_commodity' and event ='bulk-commodity-storage-change';
            ");
        return [$oldCount, $v2Count];
    }
}
