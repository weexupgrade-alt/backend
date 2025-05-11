<?php

namespace App\Console\Commands\Manuals\Permissions;

use App\Helper;
use App\Services\ExcelWriter\RoleWarehousePermissionsSheetExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ExportRoleWarehousePermissions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:exportrole-warehouse-permissions {--output=角色权限分配.xlsx : 输出文件路径} {--uploadOss=0 : 是否上传到oss}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出角色与仓库的权限分配到 Excel';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('正在导出角色与仓库的权限分配...');

        // 获取所有角色、仓库
        $roles = DB::table('admin_roles')
            ->whereNull('deleted_at')
            ->pluck('name', 'id');

        $warehouses = DB::table('warehouses')
            ->whereNull('deleted_at')
            ->where('active', true)
            ->pluck('code', 'id');

        $permissionsConfig = config('admin_permissions'); // 配置文件中的权限分组和权限

        // 生成表头
        $columns = ['权限分组', '权限名称'];
        foreach ($roles as $roleId => $roleName) {
            foreach ($warehouses as $warehouseId => $warehouseName) {
                $columns[] = "{$roleName}:{$warehouseName}";
            }
        }

        $progressBar = $this->output->createProgressBar(count($permissionsConfig));
        $progressBar->start();

        // 生成数据行
        $rows = [];
        foreach ($permissionsConfig as $group) {
            $groupName = $group['name'];
            foreach ($group['children'] as $permission) {
                $permissionName = $permission['name'];
                $permissionKey = $permission['key'];  // 获取权限的key

                // 初始化每行数据
                $row = [
                    'group'      => $groupName,
                    'permission' => $permissionName,
                ];

                // 遍历每个角色和仓库，检查是否有该权限
                foreach ($roles as $roleId => $roleName) {
                    foreach ($warehouses as $warehouseId => $warehouseName) {
                        // 查询是否有权限
                        $hasPermission = DB::table('admin_role_permissions')
                            ->whereNull('deleted_at')
                            ->where('ismenu', true)
                            ->where('group', $group['key'])  // 权限分组key
                            ->where('permission', $permissionKey)  // 权限key
                            ->where('role_id', $roleId)
                            ->where('warehouse_id', $warehouseId)
                            ->exists(); // 使用 exists() 查询是否存在该权限记录

                        $row["{$roleName}:{$warehouseName}"] = $hasPermission ? '√' : '×';
                    }
                }

                $rows[] = $row; // 将该权限项行添加到数据中
            }
            $progressBar->advance();
        }
        $progressBar->finish();
        echo PHP_EOL;

        // 导出 Excel 文件
        $outputPath = $this->option('output');
        Excel::store(new RoleWarehousePermissionsSheetExport($rows, $columns), $outputPath);

        $this->info("导出完成！文件已保存到 {$outputPath}");

        if (!$this->option('uploadOss')) {
            return;
        }

        $this->info('开始上传文件');
        $key = 'export-of-csv/' . date('Y/m') . '/' . rand(1000, 9999) . '-' . $outputPath;
        $result = Helper::uploadOss(storage_path('app/' . $outputPath), $key, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->info('上传成功');
        $url = Helper::ossUrl($result);
        $this->info('oss地址：' . $url);
        unlink(storage_path('app/' . $outputPath));
        $this->info('本地文件已删除');
    }
}
