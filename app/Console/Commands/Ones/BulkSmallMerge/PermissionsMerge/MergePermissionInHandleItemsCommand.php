<?php

namespace App\Console\Commands\Ones\BulkSmallMerge\PermissionsMerge;

use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class MergePermissionInHandleItemsCommand extends Command
{
    protected $signature = 'ones:bulk-small-merge-permissions-merge-merge-permission-in-handle-items';

    protected $description = '合并 warehouse_handle_items 表中的 permission';

    public function handle()
    {
        // 需要更新的权限名称
        $needUpdates = [
            'admin.bulk-outbound-orders.users-access'               => 'admin.outbound-orders.users-access',
            'admin.bulk-outbound-orders.commodities-access'         => 'admin.outbound-orders.commodities-access',
            'admin.bulk-outbound-orders.bulk-commodities-access'    => 'admin.outbound-orders.commodities-access',
            'admin.bulk-warehouse-entries.commodities-access'       => 'admin.warehouse-entries.commodities-access',
            'admin.bulk-warehouse-entries.bulk-commodities-access'  => 'admin.warehouse-entries.commodities-access',
            'admin.bulk-warehouse-entries.users-access'             => 'admin.warehouse-entries.users-access',
            'admin.return-plan-entries.bulk-commodities-access'     => 'admin.return-plan-entries.commodities-access',
        ];

        foreach ($needUpdates as $oldPermission => $newPermission) {
            $oldPermissionCountSql = "
                SELECT count(*) as totalcount from warehouse_handle_items WHERE permission = '{$oldPermission}';
            ";
            $oldPermissionCount = DB::selectOne($oldPermissionCountSql);
            $this->handelMsg('before {$oldPermission} oldPermissionCount:' . $oldPermissionCount->totalcount);
        }


        DB::beginTransaction();
        try {
            // 遍历数组，更新数据库中的记录
            foreach ($needUpdates as $oldPermission => $newPermission) {
                DB::table('warehouse_handle_items')
                    ->where('permission', $oldPermission)
                    ->update(['permission' => $newPermission]);
            }

            // 提交事务
            DB::commit();
        } catch (\Throwable $th) {
            // 回滚事务
            DB::rollBack();
            throw $th;
        }

        foreach ($needUpdates as $oldPermission => $newPermission) {
            $oldPermissionCountSql = "
                SELECT count(*) as totalcount from warehouse_handle_items WHERE permission = '{$oldPermission}';
            ";
            $oldPermissionCount = DB::selectOne($oldPermissionCountSql);
            $this->handelMsg('after {$oldPermission} has oldPermissionCount:' . $oldPermissionCount->totalcount);
            if (0 < $oldPermissionCount->totalcount) {
                $this->handelMsg($oldPermissionCount->totalcount . ' has {$oldPermission}', 'error');
            }
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('bulk-small-merge-permissions-merge-merge-permission-in-handle-items', $msg);
    }
}
