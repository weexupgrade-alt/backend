<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRolePermission;
use App\AdminUserPermission;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Lauthz\Models\Rule;

// @codingStandardsIgnoreStart
class RemoveDepartedPermissionsFromAdminRoleAndAdminUser20250612 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:remove-departed-permissions-from-admin-role-and-admin-user-2025-06-12 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '从管理员角色和管理员中移除已废弃的权限';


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
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('save data');
        } else {
            $this->handelMsg('not save data');
        }

        // 已废弃的权限
        $departedPermissions = [
            [
                'permission' => 'admin.warehouse-entries.users-access',
                'key' => 'warehouse-entries-users-access',
            ],
            [
                'permission' => 'admin.warehouse-entries.commodities-access',
                'key' => 'warehouse-entries-commodities-access',
            ],
            [
                'permission' => 'admin.outbound-orders.users-access',
                'key' => 'outbound-orders-users-access',
            ],
            [
                'permission' => 'admin.outbound-orders.commodities-access',
                'key' => 'outbound-orders-commodities-access',
            ],
            [
                'permission' => 'admin.return-orders.users-access',
                'key' => 'return-orders-users-access',
            ],
            [
                'permission' => 'admin.return-orders.commodities-access',
                'key' => 'return-orders-commodities-access',
            ],
            [
                'permission' => 'admin.return-plan-entries.users-access',
                'key' => 'return-plan-entries-users-access',
            ],
            [
                'permission' => 'admin.return-plan-entries.commodities-access',
                'key' => 'return-plan-entries-commodities-access',
            ],
        ];

        $progressBar = $this->output->createProgressBar(count($departedPermissions));
        $progressBar->start();
        foreach ($departedPermissions as $departedPermission) {
            // 移除角色权限
            $this->handelMsg("remove role permission: {$departedPermission['permission']}");
            $adminRolePermissionQuery = AdminRolePermission::query()
                ->whereIn('permission', [$departedPermission['permission'], $departedPermission['key']]);

            if (1 == $save) {
                $adminRolePermissionQuery->delete();
            }

            // 移除管理员权限
            $this->handelMsg("remove admin user permission: {$departedPermission['permission']}");
            $adminUserPermissionQuery = AdminUserPermission::query()
                ->whereIn('permission', [$departedPermission['permission'], $departedPermission['key']]);
            if (1 == $save) {
                $adminUserPermissionQuery->delete();
            }

            // 移除策略
            $this->handelMsg("remove rule: {$departedPermission['permission']}");
            $adminRuleQuery = Rule::query()
                ->where('v2', $departedPermission['permission'])
                ->where('ptype', 'p');

            if (1 == $save) {
                $adminRuleQuery->delete();
            }

            $progressBar->advance();
        }

        $progressBar->finish();

        $this->handelMsg('done');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('add-permissions-tmp', $msg);
    }
}
// @codingStandardsIgnoreEnd
