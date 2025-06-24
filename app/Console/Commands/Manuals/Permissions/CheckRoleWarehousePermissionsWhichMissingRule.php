<?php

namespace App\Console\Commands\Manuals\Permissions;

use App\AdminRolePermission;
use App\Helper;
use Illuminate\Console\Command;
use Lauthz\Facades\Enforcer;
use Lauthz\Models\Rule;

class CheckRoleWarehousePermissionsWhichMissingRule extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:check-role-warehouse-permissions-which-missing-rule {--uploadOss=0 : is upload to oss} {--save=0 : is save data}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'check role warehouse permissions which missing rule';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $save = (int)$this->option('save');

        $this->info('start check role warehouse permissions which missing rule');

        // 查询所有实际权限数量
        $adminRolePermissionsCount = AdminRolePermission::query()
            ->where('ismenu', false)
            ->count();

        $filenameMissingRule = 'permission_missing_rule' . date('Ymd_His') . '.csv';
        $pathMissingRule = storage_path("logs/permission-checks/{$filenameMissingRule}");

        if (!file_exists(dirname($pathMissingRule))) {
            mkdir(dirname($pathMissingRule), 0755, true);
        }

        $fileMissingRule = fopen($pathMissingRule, 'w');
        fputcsv($fileMissingRule, ['type', 'roleId', 'group', 'warehouseId', 'permission']);

        $progressBar = $this->output->createProgressBar($adminRolePermissionsCount);
        $progressBar->start();

        $missingRulePermissions = [];
        AdminRolePermission::query()
            ->where('ismenu', false)
            ->chunk(1000, function ($adminRolePermissions) use (&$progressBar, &$missingRulePermissions, $save) {
                foreach ($adminRolePermissions as $adminRolePermission) {
                    // 查询权限是否有对应的策略
                    if (
                        !Rule::query()
                            ->where('v0', 'r_' . $adminRolePermission->role_id) // 角色
                            ->where('v1', $adminRolePermission->warehouse_id) // 仓库
                            ->where('v2', $adminRolePermission->permission) // 权限路由
                            ->where('ptype', 'p')
                            ->exists()
                    ) {
                        $missingRulePermissions[] = [
                            'type' => 'missing',
                            'roleId' => $adminRolePermission->role_id,
                            'warehouseId' => $adminRolePermission->warehouse_id,
                            'permission' => $adminRolePermission->permission,
                            'group' => $adminRolePermission->group,
                        ];

                        // 添加策略
                        if (1 == $save) {
                            Enforcer::addPermissionForUser(
                                'r_' . $adminRolePermission->role_id,
                                (string)$adminRolePermission->warehouse_id,
                                $adminRolePermission->permission,
                                $adminRolePermission->admin_attributes,
                                $adminRolePermission->effect ?? 'allow'
                            );
                        }
                    }

                    $progressBar->advance();
                }
            });

        $progressBar->finish();
        echo PHP_EOL;

        foreach ($missingRulePermissions as $missingRulePermission) {
            fputcsv($fileMissingRule, [
                $missingRulePermission['type'],
                $missingRulePermission['roleId'],
                $missingRulePermission['group'],
                $missingRulePermission['warehouseId'],
                $missingRulePermission['permission'],
            ]);
        }

        fclose($fileMissingRule);

        $this->info("file saved to: {$pathMissingRule}");

        if (!$this->option('uploadOss')) {
            return;
        }

        $this->info('start upload file to oss');
        $key = 'export-of-csv/' . date('Y/m') . '/' . rand(1000, 9999) . '-' . $filenameMissingRule;
        $result = Helper::uploadOss($pathMissingRule, $key, 'text/csv');
        $this->info('upload file to oss success');
        $url = Helper::ossUrl($result);
        $this->info('oss url: ' . $url);
        unlink($pathMissingRule);
        $this->info('delete file success');
    }
}
