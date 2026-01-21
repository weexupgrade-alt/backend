<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Models\Acl\AdminPermission;
use App\Services\Menu\MenuService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\Role;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\AdminRole
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property array $permissions
 * @property mixed $menu_list
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $permission_list
 * @property-read mixed $role_permissions
 * @property-read \Kalnoy\Nestedset\Collection|\App\AdminRolePermission[] $rolePermissions
 * @property-read int|null $role_permissions_count
 */
class AdminRole extends AppModel implements RoleContract, Auditable
{
    // @codingStandardsIgnoreStart
    use \OwenIt\Auditing\Auditable;
    use Role;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'name',
    ];
    protected $appends = [
        'permission_list',
    ];

    public function getValidateRules()
    {
        return [
            'name' => 'required',
        ];
    }

    public function isSuperAdmin()
    {
        return $this->name == '超级管理';
    }

    public function getPermissionListAttribute()
    {
        /** @phpstan-ignore-next-line */
        return AdminPermission::query()->get()->makeHidden([
            'id',
            'parent_id',
            'created_at',
            'updated_at',
            'deleted_at',
        ])->toTree();
    }

    public function rolePermissions()
    {
        return $this->hasMany(AdminRolePermission::class, 'role_id', 'id');
    }

    public function getRolePermissionsAttribute()
    {
        $permissionsGroupByWarehouse = \array_flip(
            $this->rolePermissions()->groupBy('warehouse_id')
                ->pluck('warehouse_id')
                ->toArray()
        );

        foreach ($permissionsGroupByWarehouse as $key => $v) {
            if (
                Warehouse::isDisableByCode(Warehouse::find($key)->code)
            ) {
                unset($permissionsGroupByWarehouse[$key]);
                continue;
            }

            $permissionsGroupByWarehouse[$key] = $this->rolePermissions()
                ->where('warehouse_id', $key)
                ->orderBy('id')
                ->get()
                ->makeHidden([
                    'id',
                    'role_id',
                    'warehouse_id',
                    'parent_id'
                ])
                ->toTree();
        }

        return $permissionsGroupByWarehouse;
    }

    public function permissions($warehouse)
    {
        return [];
    }

    /**
     * 同步角色权限
     * @param array $rolePermissionsGroupByWarehouse 以仓库 id 为下标对的权限列表
     * @return void
     */
    public function syncPermissions(array $rolePermissionsGroupByWarehouse)
    {
        DB::transaction(function () use ($rolePermissionsGroupByWarehouse) {
            Helper::writeLog('admin-role-sync-permissions', '角色:' . $this->id);
            // 插入角色 permissions 到新表
            foreach ($rolePermissionsGroupByWarehouse as $warehouse_id => $groups) {
                Helper::writeLog('admin-role-sync-permissions', '仓库:' . $warehouse_id);

                // 遍历一级权限组
                foreach ($groups as $group) {
                    // 查询对应的一级权限节点
                    /** @var AdminRolePermission $groupPermission */
                    $groupPermission = AdminRolePermission::query()
                        ->where('role_id', $this->id)
                        ->where('warehouse_id', $warehouse_id)
                        ->where('group', $group['group'])
                        ->where('permission', $group['permission'])
                        ->where('ismenu', $group['ismenu'])
                        ->first();

                    // 删除权限
                    if (isset($group['deleted']) && true == $group['deleted']) {
                        if ($groupPermission) { /** @phpstan-ignore-line */
                            // 删除策略
                            $this->rolePermissions()
                                ->where('warehouse_id', $warehouse_id)
                                ->where('group', $group['group'])
                                ->where('ismenu', false)
                                ->eachById(function (AdminRolePermission $rolePermission) {
                                    // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                    if (
                                        !$this->rolePermissions()
                                            ->where('warehouse_id', $rolePermission->warehouse_id)
                                            ->where('id', '<>', $rolePermission->id)
                                            ->where('permission', $rolePermission->permission)
                                            ->where('ismenu', false)
                                            ->where('effect', $rolePermission->effect)
                                            ->exists()
                                    ) {
                                        $res = Enforcer::deletePermissionForUser(
                                            'r_' . $rolePermission->role_id,
                                            (string)$rolePermission->warehouse_id,
                                            $rolePermission->permission,
                                            $rolePermission->admin_attributes ?? '',
                                            $rolePermission->effect
                                        );
                                        Helper::writeLog('admin-role-sync-permissions', '删除一级权限-策略-' . $rolePermission->permission . '-是否删除成功');
                                        Helper::writeLog('admin-role-sync-permissions', (string)$res);
                                    }
                                });

                            // 删除权限节点及所有子孙节点
                            $groupPermission->delete();
                        }

                    // 更新或新增
                    } else {
                        // 不存在一级权限节点则增加
                        if (!$groupPermission) { /** @phpstan-ignore-line */
                            /** @var AdminRolePermission $groupPermission */
                            $groupPermission = AdminRolePermission::create([
                                'role_id'       => $this->id,
                                'warehouse_id'  => $warehouse_id,
                                'group'         => $group['group'],
                                'permission'    => $group['permission'],
                                'ismenu'        => $group['ismenu'],
                            ]);
                            Helper::writeLog('admin-role-sync-permissions', '不存在一级权限节点:' . json_encode($group, JSON_PRETTY_PRINT));
                        }

                        // 遍历二级权限组
                        foreach ($group['children'] as $permissions) {
                            // 查询对应的二级权限节点
                            /** @var AdminRolePermission $subGroupPermission */
                            $subGroupPermission = AdminRolePermission::query()
                                ->where('role_id', $this->id)
                                ->where('warehouse_id', $warehouse_id)
                                ->where('group', $permissions['group'])
                                ->where('permission', $permissions['permission'])
                                ->where('ismenu', $permissions['ismenu'])
                                ->first();


                            // 删除二级权限节点
                            if (isset($permissions['deleted']) && true == $permissions['deleted']) {
                                if ($subGroupPermission) { /** @phpstan-ignore-line */
                                    // 删除策略
                                    $subGroupPermission->children()
                                        ->where('ismenu', false)
                                        ->eachById(function (AdminRolePermission $rolePermission) {
                                            // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                            if (
                                                !$this->rolePermissions()
                                                    ->where('warehouse_id', $rolePermission->warehouse_id)
                                                    ->where('id', '<>', $rolePermission->id)
                                                    ->where('permission', $rolePermission->permission)
                                                    ->where('ismenu', false)
                                                    ->where('effect', $rolePermission->effect)
                                                    ->exists()
                                            ) {
                                                $res = Enforcer::deletePermissionForUser(
                                                    'r_' . $rolePermission->role_id,
                                                    (string)$rolePermission->warehouse_id,
                                                    $rolePermission->permission,
                                                    $rolePermission->admin_attributes ?? '',
                                                    $rolePermission->effect
                                                );
                                                Helper::writeLog('admin-role-sync-permissions', '删除二级权限-策略-' . $rolePermission->permission . '-是否删除成功');
                                                Helper::writeLog('admin-role-sync-permissions', (string)$res);
                                            }
                                        });

                                    // 删除权限
                                    $subGroupPermission->delete();
                                }
                            // 更新或新增
                            } else {
                                // 不存在二级权限节点则增加
                                if (!$subGroupPermission) { /** @phpstan-ignore-line */
                                    /** @var AdminRolePermission $subGroupPermission */
                                    $subGroupPermission = AdminRolePermission::create(
                                        [
                                            'role_id'       => $this->id,
                                            'warehouse_id'  => $warehouse_id,
                                            'group'         => $permissions['group'],
                                            'permission'    => $permissions['permission'],
                                            'ismenu'        => $permissions['ismenu'],
                                        ],
                                        $groupPermission
                                    );

                                    Helper::writeLog('admin-role-sync-permissions', '更新或增加-不存在二级权限节点:' . json_encode($permissions, JSON_PRETTY_PRINT));
                                // 删除二级权限节点下属权限条目及权限策略
                                } else {
                                    $subGroupPermission->children()
                                        ->eachById(function (AdminRolePermission $rolePermission) {
                                            // 如果是实际权限，删除对应的策略
                                            if (!$rolePermission->ismenu) {
                                                // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                                if (
                                                    !$this->rolePermissions()
                                                        ->where('warehouse_id', $rolePermission->warehouse_id)
                                                        ->where('id', '<>', $rolePermission->id)
                                                        ->where('permission', $rolePermission->permission)
                                                        ->where('ismenu', false)
                                                        ->where('effect', $rolePermission->effect)
                                                        ->exists()
                                                ) {
                                                    $res = Enforcer::deletePermissionForUser(
                                                        'r_' . $rolePermission->role_id,
                                                        (string)$rolePermission->warehouse_id,
                                                        $rolePermission->permission,
                                                        $rolePermission->admin_attributes,
                                                        $rolePermission->effect
                                                    );

                                                    Helper::writeLog('admin-role-sync-permissions', '更新二级权限-策略-' . $rolePermission->permission . '-是否删除成功');
                                                    Helper::writeLog('admin-role-sync-permissions', (string)$res);
                                                }
                                            }
                                        });
                                    $subGroupPermission->children()->delete();
                                    $subGroupPermission->save();
                                }

                                // 重新插入具体权限条目和权限策略
                                foreach ($permissions['children'] as $permission) {
                                    AdminRolePermission::create(
                                        [
                                            'role_id'           => $this->id,
                                            'warehouse_id'      => $warehouse_id,
                                            'group'             => $permission['group'],
                                            'permission'        => $permission['permission'],
                                            'admin_attributes'  => $permission['admin_attributes'],
                                            'attributes'        => $permission['attributes'],
                                            'effect'            => $permission['effect'] ?? 'allow',
                                        ],
                                        $subGroupPermission
                                    );

                                    $res = Enforcer::addPermissionForUser(
                                        'r_' . $this->id,
                                        (string)$warehouse_id,
                                        $permission['permission'],
                                        $permission['admin_attributes'],
                                        $permission['effect'] ?? 'allow'
                                    );
                                    Helper::writeLog('admin-role-sync-permissions', '更新或增加-策略-' . $permission['permission'] . '-是否添加成功');
                                    Helper::writeLog('admin-role-sync-permissions', (string)$res);
                                }
                            }
                        }
                    }
                }

                // 同步指定角色仓库的菜单
                $this->organizeAndSyncWarehouseMenuKeys($warehouse_id);
            }
        });
    }

    /**
     * 删除角色权限，从管理员已分配角色中移除该角色
     * @return void
     */
    public function deletePermissions()
    {
        DB::transaction(function () {
            $this->rolePermissions()->delete();
            $roleHasAdmins = Enforcer::getUsersForRole('r_' . $this->id);
            foreach ($roleHasAdmins as $admin) {
                Enforcer::deleteRoleForUser((string)$admin, 'r_' . $this->id);
            }
            Enforcer::deletePermissionsForUser('r_' . $this->id);
        });
    }

    public function getWarehouseMenuKeysAttribute()
    {
        return AdminRoleMenu::query()
            ->where('admin_role_id', $this->id)
            ->get([
                'warehouse_id',
                'menu_keys',
            ])
            ->toArray();
    }

    /**
     * 获取管理员角色仓库菜单 keys
     * @return array
     */
    public function getWarehouseMenuKeysByWarehouseId(int $warehouse_id)
    {
        return AdminRoleMenu::query()
            ->where('admin_role_id', $this->id)
            ->where('warehouse_id', $warehouse_id)
            ->whereNotNull('menu_keys')
            ->value('menu_keys');
    }

    /**
     * 获取角色指定仓库拥有的菜单数据
     * @param int $warehouse_id
     * @return array
     */
    public function getWarehouseMenus($warehouse_id)
    {
        $warehouseMenuKeys = AdminRoleMenu::query()
            ->where('admin_role_id', $this->id)
            ->where('warehouse_id', $warehouse_id)
            ->whereNotNull('menu_keys')
            ->value('menu_keys');

        if (empty($warehouseMenuKeys)) {
            return [];
        }

        $menuService = app(MenuService::class);
        return $menuService->filterMenusByKeys(config('admin_menus'), $warehouseMenuKeys);
    }

    /**
     * 同步角色仓库菜单
     * @param array $warehousesMenuKeys
     * @return void
     */
    public function syncWarehouseMenuKeys(array $warehousesMenuKeys)
    {
        foreach ($warehousesMenuKeys as $warehouseMenuKeys) {
            AdminRoleMenu::updateOrCreate(
                [
                    'admin_role_id' => $this->id,
                    'warehouse_id' => $warehouseMenuKeys['warehouse_id'],
                ],
                [
                    'menu_keys' => $warehouseMenuKeys['menu_keys'],
                ]
            );
        }
    }

    /**
     * 整理角色仓库菜单数据并同步
     * @param int $warehouse_id
     * @return void
     */
    public function organizeAndSyncWarehouseMenuKeys(int $warehouse_id)
    {
        // 1. 拿到所有二级权限的 key
        $subGroupPermissionKeys = AdminRolePermission::query()
            ->where('role_id', $this->id)
            ->where('warehouse_id', $warehouse_id)
            ->where('parent_id', '<>', null)
            ->where('ismenu', true)
            ->pluck('permission')
            ->toArray();

        // 2. 拿到权限的关联菜单数据
        $relatedMenus = AdminPermission::query()
            ->whereIn('key', $subGroupPermissionKeys)
            ->whereRaw("related_menus::text <> '[]'")
            ->pluck('related_menus')
            ->toArray();

        // 3. 将取到的关联菜单，相同的 key 合并到一起
        $mergedMenus = collect($relatedMenus)
            ->mapToGroups(fn ($item) => $item)
            ->map(fn ($group) => array_merge(...$group))
            ->all();

        // 追加通用菜单
        // 首页面板菜单，所有管理员都有这个菜单，没有对应的权限配置，需要单独追加
        $mergedMenus = array_merge($mergedMenus, [
            'menu-home' => [
                'menu-home-child'
            ]
        ]);

        // 密码修改菜单，所有管理员都有这个菜单，没有对应的权限配置，需要单独追加
        $mergedMenus['system-setting'] = array_merge(
            $mergedMenus['system-setting'] ?? [],
            ['change-password']
        );

        // 超级管理员角色，追加「权限管理」菜单，因为这个功能只对超级管理角色开放，没有对应的权限配置，需要单独追加
        if ($this->isSuperAdmin()) {
            $mergedMenus['system-setting'] = array_merge(
                $mergedMenus['system-setting'],
                ['admin-permissions-setting']
            );
        }

        $warehousesMenuKeys = [
            [
                'warehouse_id' => $warehouse_id,
                'menu_keys' => $mergedMenus,
            ]
        ];

        // 4. 同步角色仓库菜单
        $this->syncWarehouseMenuKeys($warehousesMenuKeys);
    }
    // @codingStandardsIgnoreEnd
}
