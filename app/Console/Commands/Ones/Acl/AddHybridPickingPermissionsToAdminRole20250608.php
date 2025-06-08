<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class AddHybridPickingPermissionsToAdminRole20250608 extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:permissions:add-hybrid-picking-permissions-to-role-2025-06-08 {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '给拥有「扫描出库权限」的管理员角色分配混合拣货权限';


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

        // permisions：要添加的权限组
        $addPermissionGroups = [
            // 以下仅为示例，方便单元测试通过，实际执行时，请替换为实际数据
            // 把 admin_permissions.php 中对应的权限组，转换成如下格式进行添加，注意一定要保证完整的层级结构和顺序
            [
                'group' => 'outbound-orders-scan', // 表示 admin_permissions.php 中「一级权限组」的 key
                'permission' => 'outbound-orders-scan', // 这一层级的 permission 表示 admin_permissions.php 中「一级权限组」的 key
                'admin_attributes' => null, // 保持结构的字段
                'attributes' => null, // 保持结构的字段
                'effect' => 'allow', // 保持结构的字段
                'ismenu' => true, // 保持结构的字段
                'children' => [ // 表示 admin_permissions.php 中「一级权限组」的 children
                    [
                        'group' => 'outbound-orders-scan',
                        'permission' => 'batch-outbound-orders-cancel-hybrid-picking',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'outbound-orders-scan',
                                'permission' => 'admin.batch-outbound-orders.cancel-hybrid-picking',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'outbound-orders-scan',
                        'permission' => 'hybrid-picking-order-job-status',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'outbound-orders-scan',
                                'permission' => 'admin.hybrid-picking.order-job-status',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'outbound-orders-scan',
                        'permission' => 'hybrid-picking-get-order-job',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'outbound-orders-scan',
                                'permission' => 'admin.hybrid-picking.get-order-job',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'outbound-orders-scan',
                        'permission' => 'hybrid-picking-scan-order',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'outbound-orders-scan',
                                'permission' => 'admin.hybrid-picking.scan-order',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'outbound-orders-scan',
                        'permission' => 'hybrid-picking-order-job-result',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'outbound-orders-scan',
                                'permission' => 'admin.hybrid-picking.order-job-result',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ]
                ]
            ],
            [
                'group' => 'hybrid-picking', // 表示 admin_permissions.php 中「一级权限组」的 key
                'permission' => 'hybrid-picking', // 这一层级的 permission 表示 admin_permissions.php 中「一级权限组」的 key
                'admin_attributes' => null, // 保持结构的字段
                'attributes' => null, // 保持结构的字段
                'effect' => 'allow', // 保持结构的字段
                'ismenu' => true, // 保持结构的字段
                'children' => [ // 表示 admin_permissions.php 中「一级权限组」的 children
                    [
                        'group' => 'hybrid-picking',
                        'permission' => 'hybrid-picking-order-jobs-index',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'hybrid-picking',
                                'permission' => 'admin.hybrid-picking.order-jobs.index',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ],
                            [
                                'group' => 'hybrid-picking',
                                'permission' => 'admin.hybrid-picking.order-job-tasks',
                                'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                'attributes' => null,
                                'effect' => 'allow',
                                'ismenu' => false,
                                'children' => []
                            ]
                        ],
                    ],
                    [
                        'group' => 'hybrid-picking',
                        'permission' => 'hybrid-picking-event-logs-index',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'effect' => 'allow',
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'hybrid-picking',
                                'permission' => 'admin.hybrid-picking.event-logs.index',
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

        // 查询拥 「扫描出库」 相关权限的角色及仓库
        $roleIds = DB::select(<<<EOF
            SELECT role_id, json_agg(DISTINCT warehouse_id) AS warehouse_ids
            FROM admin_role_permissions
            where "permission" in ('admin.outbound-orders.search')
            GROUP BY role_id;
        EOF);
        $roleIds = json_decode(json_encode($roleIds), true);

        $progressBar = $this->output->createProgressBar(count($roleIds));
        $progressBar->start();
        foreach ($roleIds as $roleId) {
            // 查询角色
            /** @var AdminRole $role */
            $role = AdminRole::query()
                ->find($roleId['role_id']);

            $this->handelMsg('start handle role:' . $role->id);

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
                $this->handelMsg("warehouse:" . $wareHouse->id);
                // 当前角色权限没有该仓库则直接添加
                if (!isset($currentPermissions[$wareHouse->id])) {
                    $this->handelMsg("current permission has no this warehouse:" . $role->id);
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
                        $this->handelMsg("no exist first level permission group, add it");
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
                        $this->handelMsg("second level permission group, add it");
                        $updatePermissions[$wareHouse->id][$addKey]['children'][$addKey2] = $addPermissionGroupL2;
                        $updatePermissions[$wareHouse->id][$addKey]['children'] = array_values($updatePermissions[$wareHouse->id][$addKey]['children']);
                    }
                }
            }

            // 同步角色权限
            if (1 == $save) {
                $role->syncPermissions($updatePermissions);
            }
            $this->handelMsg("update permissions:" . json_encode($updatePermissions));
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

        Helper::WriteLog('add-permissions-tmp', $msg);
    }
}
