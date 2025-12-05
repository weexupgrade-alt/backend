<?php

namespace App\Console\Commands\Ones\Acl;

// @codingStandardsIgnoreStart
use App\AdminRole;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class AddOfflineChargePermissionsToAdminRole20251103 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:add-offline-charge-permissions-to-role {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '给角色新增线下充值操作权限';// @codingStandardsIgnoreLine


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
        $roleIds = [
            8, // SALES_MANAGER
            9, // SALES
            10,// CS_MANAGER
            11 // CUSTOMER_SERVICE
        ];

        // warehouses：要添加的仓库，不填表示所有仓库
        $warehouseIds = [];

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
                        'permission' => 'offline-charge-create',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.store',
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
                        'permission' => 'offline-charge-update',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.update',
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
                        'permission' => 'offline-charge-bank-accounts',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.bank-accounts',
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
                        'permission' => 'offline-charge-confirm',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.confirm',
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
                        'permission' => 'offline-charge-revert',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.revert',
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
                        'permission' => 'offline-charge-resubmit',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.resubmit',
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
                        'permission' => 'offline-charge-destroy',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'charge-orders',
                                'permission' => 'admin.offline-charge.destroy',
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


        // 查询角色
        /** @psalm-suppress TypeDoesNotContainType */
        $roles = AdminRole::query()->whereIn('id', $roleIds)->get();

        // 查询仓库
        /** @psalm-suppress TypeDoesNotContainType */
        if (count($warehouseIds) > 0) { /** @phpstan-ignore-line */
            $wareHouses = Warehouse::query()
                ->whereIn('id', $warehouseIds)
                ->where('active', true)
                ->get();
        } else {
            $wareHouses = Warehouse::query()
                ->where('active', true)
                ->get();
        }

        $progressBar = $this->output->createProgressBar(count($roles));
        $progressBar->start();
        /** @var AdminRole $role */
        foreach ($roles as $role) {
            $currentPermissions = json_decode(json_encode($role->role_permissions), true);
            $this->handelMsg("角色：" . $role->id);
            $this->handelMsg("当前角色权限：" . json_encode($currentPermissions, JSON_PRETTY_PRINT));

            $updatePermissions = [];
            // 按仓库添加
            foreach ($wareHouses as $wareHouse) {
                /** @var Warehouse $wareHouse */
                $this->handelMsg("仓库：" . $wareHouse->id);
                // 当前角色权限没有该仓库则直接添加
                if (!isset($currentPermissions[$wareHouse->id])) {
                    $this->handelMsg("当前权限没有该仓库：" . $role->id);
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
                        $this->handelMsg("没有一级权限组，直接加进去");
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
                        // 不管有没有二级权限组，直接赋值
                        $this->handelMsg("二级权限组，直接赋值");
                        $updatePermissions[$wareHouse->id][$addKey]['children'][$addKey2] = $addPermissionGroupL2;
                        $updatePermissions[$wareHouse->id][$addKey]['children'] = array_values($updatePermissions[$wareHouse->id][$addKey]['children']);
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