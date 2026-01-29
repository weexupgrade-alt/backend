<?php

namespace App\Console\Commands\Manuals\Permissions;

use App\AdminRole;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class CopyAllRolesOneWarehousePermissionsToAnotherOne extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:permissions:copy-one-warehouse-permissions-to-another-one {--fromWarehouse=0} {--toWarehouse=0} {--adminRoleId=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreStart
    protected $description = '复制一个仓库的权限到另一个仓库，不指定角色时默认复制所有角色';
    // 例如：新增仓库 2，需要给超管角色的仓库 2 添加所有权限，使用如下命令，复制超管仓库 1 的权限到仓库 2
    // php artisan manuals:permissions:copy-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2 --adminRoleId=1 --save=1

    // 例如：新增仓库 4，权限配置需要照搬仓库 3，那么就把所有角色的仓库 3 权限复制到仓库 4
    // php artisan manuals:permissions:copy-one-warehouse-permissions-to-another-one --fromWarehouse=3 --toWarehouse=4 --save=1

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
        $fromWarehouse = (int)$this->option('fromWarehouse');
        $toWarehouse = (int)$this->option('toWarehouse');

        if (!$fromWarehouse || !$toWarehouse) {
            $this->handelMsg('缺少来源仓库或者目标仓库', 'error');
            exit(1);
        }

        $fromWarehouse = Warehouse::query()
                ->where('active', true)
                ->where('id', $fromWarehouse)
                ->first();

        $toWarehouse = Warehouse::query()
                ->where('active', true)
                ->where('id', $toWarehouse)
                ->first();

        if (!$fromWarehouse || !$toWarehouse) {
            $this->handelMsg('来源仓库或者目标仓库不存在', 'error');
            exit(1);
        }

        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 读取所有角色
        $adminRoleId = (int)$this->option('adminRoleId');

        if ($adminRoleId) {
            $roles = AdminRole::query()
                ->where('id', $adminRoleId)
                ->get();
        } else {
            $roles = AdminRole::all();
        }

        // 遍历所有角色
        $progressBar = $this->output->createProgressBar(count($roles));
        $progressBar->start();

        /** @var AdminRole $role */
        foreach ($roles as $role) {
            $this->handelMsg('开始处理角色：' . $role->name);

            // 读取角色来源仓库的权限
            $currentPermissions = json_decode(json_encode($role->role_permissions), true);
            $addPermissionGroups = $currentPermissions[$fromWarehouse->id] ?? [];

            if (empty($addPermissionGroups)) {
                $this->handelMsg('角色：' . $role->name . ' 没有来源仓库权限', 'error');
                continue;
            }

            $updatePermissions = [];
            // 当前角色权限没有该仓库则直接添加
            if (!isset($currentPermissions[$toWarehouse->id])) {
                $this->handelMsg("当前权限没有该仓库：" . $role->id);
                $updatePermissions[$toWarehouse->id] = $addPermissionGroups;
            } else {
                // 有该仓库
                $updatePermissions[$toWarehouse->id] = [];
                foreach ($addPermissionGroups as $addKey => $addPermissionGroup) {
                    // 一级权限组
                    $existKey = null;
                    // 判断是否存在一级权限组
                    foreach ($currentPermissions[$toWarehouse->id] as $key => $currentPermissionGroup) {
                        if (
                            isset($currentPermissionGroup['group'])
                            && isset($currentPermissionGroup['permission'])
                            && $currentPermissionGroup['group'] == $addPermissionGroup['group']
                            && $currentPermissionGroup['permission'] ==  $addPermissionGroup['permission']
                        ) {
                            $existKey = $key;
                            continue;
                        }
                    }

                    // 没有一级权限组，直接加进去
                    if (null === $existKey) {
                        $this->handelMsg("没有一级权限组，直接加进去");
                        $updatePermissions[$toWarehouse->id][$addKey] = $addPermissionGroup;
                        continue;
                    }

                    // 有一级权限组
                    $updatePermissions[$toWarehouse->id][$addKey] = [
                        'group' => $addPermissionGroup['group'],
                        'permission' => $addPermissionGroup['permission'],
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [],
                    ];
                    foreach ($addPermissionGroup['children'] as $addKey2 => $addPermissionGroupL2) {
                        // 不管有没有二级权限组，直接赋值
                        $this->handelMsg("二级权限组，直接赋值");
                        $updatePermissions[$toWarehouse->id][$addKey]['children'][$addKey2] = $addPermissionGroupL2;
                        $updatePermissions[$toWarehouse->id][$addKey]['children'] = array_values($updatePermissions[$toWarehouse->id][$addKey]['children']);
                    }
                }
            }

            // 同步角色权限
            if (1 == $save) {
                $role->syncPermissions($updatePermissions);
            }
            $this->handelMsg("更新权限为：" . json_encode($updatePermissions, JSON_PRETTY_PRINT));
            $progressBar->advance();
        }
        $progressBar->finish();
        $this->handelMsg('处理完成');
        // @codingStandardsIgnoreEnd
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('copy-all-roles-one-warehouse-permissions-to-another-one', $msg);
    }
}
