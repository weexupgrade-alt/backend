<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class AddChargeOrdersPermissionsToAdminRole20250831 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:permissions:add-charge-orders-permissions-to-role-2025-08-31 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给拥有 admin.user-statements.store 权限的管理员分配充值管理权限'; // @codingStandardsIgnoreLine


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
            $this->handelMsg('保存数据'); // @codingStandardsIgnoreLine
        } else {
            $this->handelMsg('不保存数据'); // @codingStandardsIgnoreLine
        }

        // permisions：要添加的权限组
        $addPermissionGroups = [
            // 添加「充值管理」分组下的所有权限
            [
                'group' => 'charge-orders', // 表示 admin_permissions.php 中「一级权限组」的 key
                'permission' => 'charge-orders', // 这一层级的 permission 表示 admin_permissions.php 中「一级权限组」的 key
                'admin_attributes' => null, // 保持结构的字段
                'attributes' => null, // 保持结构的字段
                'effect' => 'allow', // 保持结构的字段
                'ismenu' => true, // 保持结构的字段
                'children' => [ // 表示 admin_permissions.php 中「一级权限组」的的 children
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-index',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.index',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-index-export-excel',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.index.export-excel',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-show',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.show',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-approve',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.approve',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-reject',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.reject',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-invoice-approve',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.invoice-approve',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'charge-orders',
                        'permission' => 'charge-orders-invoice-reject',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.charge-orders.invoice-reject',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ]
                ]
            ]
        ];


        $roleIds = DB::select(<<<EOF
            SELECT role_id, json_agg(DISTINCT warehouse_id) AS warehouse_ids
            FROM admin_role_permissions
            where "permission" in ('admin.financial-transactions.index') and deleted_at is null
            GROUP BY role_id;
        EOF);
        $roleIds = json_decode(json_encode($roleIds), true);

        $progressBar = $this->output->createProgressBar(count($roleIds));
        $progressBar->start();
        foreach ($roleIds as $roleId) {
            try {
            // 查询角色
            /** @var AdminRole $role */
                $role = AdminRole::query()
                ->find($roleId['role_id']);

                $this->handelMsg('开始处理角色：' . $role->id); // @codingStandardsIgnoreLine

            // 查询拥有权限的仓库
                $wareHouses = Warehouse::query()
                ->whereIn('id', json_decode($roleId['warehouse_ids'], true))
                ->get();

                $currentPermissions = json_decode(json_encode($role->role_permissions), true);

                $updatePermissions = [];
            // 按仓库添加
                foreach ($wareHouses as $wareHouse) {
                    /**
                     * @psalm-suppress UndefinedMagicPropertyFetch
                     */
                    $this->handelMsg("仓库：" . $wareHouse->id); // @codingStandardsIgnoreLine
                    // 当前角色权限没有该仓库则直接添加
                    if (!isset($currentPermissions[$wareHouse->id])) {
                        $this->handelMsg("当前权限没有该仓库：" . $role->id); // @codingStandardsIgnoreLine
                        $updatePermissions[$wareHouse->id] = $addPermissionGroups;
                        continue;
                    }

                    // 有该仓库
                    $updatePermissions[$wareHouse->id] = [];
                    foreach ($addPermissionGroups as $addKey => $addPermissionGroup) {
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
                            $this->handelMsg("没有一级权限组，直接加进去"); // @codingStandardsIgnoreLine
                            $updatePermissions[$wareHouse->id][$addKey] = $addPermissionGroup;
                            continue;
                        }

                        // 有一级权限组
                        $updatePermissions[$wareHouse->id][$addKey] = [
                        'group' => $addPermissionGroup['group'],
                        'permission' => $addPermissionGroup['permission'],
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [],
                        ];
                        foreach ($addPermissionGroup['children'] as $addKey2 => $addPermissionGroupL2) {
                            // 二级权限组
                            $existKeyL2 = null;
                            // 判断是否存在二级权限组
                            if (isset($currentPermissions[$wareHouse->id][$existKey]['children'])) {
                                foreach ($currentPermissions[$wareHouse->id][$existKey]['children'] as $keyL2 => $currentPermissionGroupL2) {
                                    if (
                                        isset($currentPermissionGroupL2['group'])
                                        && isset($currentPermissionGroupL2['permission'])
                                        && $currentPermissionGroupL2['group'] == $addPermissionGroupL2['group']
                                        && $currentPermissionGroupL2['permission'] ==  $addPermissionGroupL2['permission']
                                    ) {
                                        $existKeyL2 = $keyL2;
                                        continue;
                                    }
                                }
                            }

                            // 没有二级权限组，直接加进去
                            if (null === $existKeyL2) {
                                $this->handelMsg("没有二级权限组，直接加进去"); // @codingStandardsIgnoreLine
                                $updatePermissions[$wareHouse->id][$addKey]['children'][$addKey2] = $addPermissionGroupL2;
                            } else {
                                // 有二级权限组，合并三级权限
                                $this->handelMsg("有二级权限组，合并三级权限"); // @codingStandardsIgnoreLine
                                $updatePermissions[$wareHouse->id][$addKey]['children'][$addKey2] = [
                                    'group' => $addPermissionGroupL2['group'],
                                    'permission' => $addPermissionGroupL2['permission'],
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'effect' => 'allow',
                                    'ismenu' => true,
                                    'children' => $addPermissionGroupL2['children'],
                                ];
                            }
                            $updatePermissions[$wareHouse->id][$addKey]['children'] = array_values($updatePermissions[$wareHouse->id][$addKey]['children']);
                        }
                    }
                }

                // 同步角色权限
                if (1 == $save) {
                    $this->info(json_encode($updatePermissions));

                    $role->syncPermissions($updatePermissions);
                }
                $this->handelMsg("更新权限为：" . json_encode($updatePermissions)); // @codingStandardsIgnoreLine
                $progressBar->advance();
            } catch (\Throwable $e) {
                $this->handelMsg("处理角色 {$roleId['role_id']} 异常：" . $e->getMessage(), 'error'); // @codingStandardsIgnoreLine
                continue;
            }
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

        Helper::WriteLog('temp', $msg);
    }
}
