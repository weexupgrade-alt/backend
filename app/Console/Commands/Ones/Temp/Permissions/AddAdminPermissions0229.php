<?php

namespace App\Console\Commands\Ones\Temp\Permissions;

use App\AdminRole;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AddAdminPermissions0229 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:temp:add-permissions-to-role-0229 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给角色新增、更新权限（新版权限）';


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
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // roles: 要添加的角色，不填表示读取所有角色
        $roleIds = [1];

        // warehouses：要添加的仓库，不填表示所有仓库
        $warehouseIds = [];

        // permisions：要添加的权限组
        $addPermissionGroups = [
            // 以下仅为示例，方便单元测试通过，实际执行时，请替换为实际数据
            // 把 admin_permissions.php 中对应的权限组，转换成如下格式进行添加，注意一定要保证完整的层级结构和顺序
            // 添加「账号」分组下的两个权限
            [
                'group' => 'tools', // 表示 admin_permissions.php 中「一级权限组」的 key
                'permission' => 'tools', // 这一层级的 permission 表示 admin_permissions.php 中「一级权限组」的 key
                'admin_attributes' => null, // 保持结构的字段
                'attributes' => null, // 保持结构的字段
                'effect' => 'allow', // 保持结构的字段
                'ismenu' => true, // 保持结构的字段
                'children' => [ // 表示 admin_permissions.php 中「一级权限组」的的 children
                    [
                        'group' => 'tools', // 表示 admin_permissions.php 中「一级权限组」的 key
                        'permission' => '20', // 表示 admin_permissions.php 中「二级权限组」所在的数字下标
                        'attributes' => null, // 保持结构的字段
                        'effect' => 'allow', // 保持结构的字段
                        'ismenu' => true, // 保持结构的字段
                        'children' => [ // 表示 admin_permissions.php 中「二级权限组」的 values
                            [
                                'group' => 'tools', // 表示 admin_permissions.php 中「一级权限组」的 key
                                'permission' => 'admin.warehouse-bind-channels.index', // 表示 admin_permissions.php 中「二级权限组」的 values 中的具体权限
                                'admin_attributes' => 'r.admin_rule.password_verify == 1', // 保持字段结构
                                'attributes' => null, // 查询参数
                                'effect' => 'allow', //  允许还是拒绝： allow/允许,deny/拒绝
                                'ismenu' => false, // 保持默认
                                'children' => [] // 保持数据结构
                            ],
                        ],
                    ],
                    [
                        'group' => 'tools',
                        'permission' => '21',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'tools',
                                'permission' => 'admin.warehouse-bind-channels.save',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ],
                        ],
                    ],
                ]
            ],
        ];

        // 查询角色
        $roles = AdminRole::query()->whereIn('id', $roleIds)->get();

        // 查询仓库
        $wareHouses = Warehouse::query()
            ->where('active', true)
            ->get();

        $progressBar = $this->output->createProgressBar(count($roles));
        $progressBar->start();
        /** @var AdminRole $role */
        foreach ($roles as $role) {
            $currentPermissions = json_decode(json_encode($role->role_permissions), true);
            $this->handelMsg("角色：" . $role->id);
            $this->handelMsg("当前角色权限：" . json_encode($currentPermissions, JSON_PRETTY_PRINT));

            // 按仓库添加
            foreach ($wareHouses as $wareHouse) {
                $this->handelMsg("仓库：" . $wareHouse->id);
                // 当前角色权限没有该仓库则直接添加
                if (!isset($currentPermissions[$wareHouse->id])) {
                    $this->handelMsg("当前权限没有该仓库：" . $role->id);
                    $currentPermissions[$wareHouse->id] = $addPermissionGroups;
                    continue;
                }

                foreach ($addPermissionGroups as $addPermissionGroup) {
                    // 一级权限组
                    $existKey = null;
                    // 判断是否存在一级权限组
                    foreach ($currentPermissions[$wareHouse->id] as $key => $currentPermissionGroup) {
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
                        $currentPermissions[$wareHouse->id][] = $addPermissionGroup;
                        continue;
                    }


                    // 有一级权限组
                    foreach ($addPermissionGroup['children'] as $addPermissionGroupL2) {
                        // 二级权限组
                        $existKey2 = null;
                        // 判断是否存在二级权限组
                        foreach ($currentPermissions[$wareHouse->id][$existKey]['children'] as $key2 => $currentPermissionGroupL2) {
                            // 没有二级权限组，直接加进去
                            if (
                                isset($currentPermissionGroupL2['group'])
                                && isset($currentPermissionGroupL2['permission'])
                                && $currentPermissionGroupL2['group'] == $addPermissionGroupL2['group']
                                && $currentPermissionGroupL2['permission'] ==  $addPermissionGroupL2['permission']
                            ) {
                                $existKey2 = $key2;
                                continue;
                            }
                        }

                        // 没有二级权限组，直接加进去
                        if (null === $existKey2) {
                            $this->handelMsg("没有二级权限组，直接加进去");
                            $currentPermissions[$wareHouse->id][$existKey]['children'][] = $addPermissionGroupL2;
                            continue;
                        }

                        // 有二级权限组，进行替换
                        $currentPermissions[$wareHouse->id][$existKey]['children'][$existKey2] = $addPermissionGroupL2;
                    }
                }
            }

            // 同步角色权限
            if (1 == $save) {
                $role->syncPermissions($currentPermissions);
            }
            $this->handelMsg("更新权限为：" . json_encode($currentPermissions, JSON_PRETTY_PRINT));
            $progressBar->advance();
        }

        $progressBar->finish();
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('add-permissions-to-role', $msg);
    }
}
