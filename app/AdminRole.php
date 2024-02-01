<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\Role;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use OwenIt\Auditing\Contracts\Auditable;

class AdminRole extends AppModel implements RoleContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use Role;
    use HasSnowflakePrimary;

    public $cacheFor = 0;
    protected static $flushCacheOnUpdate = true;

    protected $fillable = ['name', 'permissions'];
    protected $casts = [
        'permissions' => 'array',
    ];
    protected $appends = [
        'permission_list',
        'role_permissions',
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
        return config('admin_permissions');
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
        $permissions = $this->permissions;
        if (!isset($permissions[$warehouse->code])) {
            return [];
        }

        $res = [];
        $permissions = $permissions[$warehouse->code];
        foreach ($permissions as $group) {
            foreach ($group as $p) {
                if (str_contains($p, ",")) {
                    $res = array_merge($res, explode(",", $p));
                } else {
                    $res[] = $p;
                }
            }
        }

        return $res;
    }

    /**
     * 同步角色权限
     * @param array $rolePermissionsGroupByWarehouse 以仓库 id 为下标对的权限列表
     * @param array $warehousesToUpdate 需要更新的仓库ids [1, 2]
     * @return void
     */
    public function syncPermissions(array $rolePermissionsGroupByWarehouse, array $warehousesToUpdate)
    {
        DB::transaction(function () use ($rolePermissionsGroupByWarehouse, $warehousesToUpdate) {
            Helper::writeLog('admin-role-sync-permissions', '角色:' . $this->id);
            Helper::writeLog('admin-role-sync-permissions', '需要更新的仓库');
            Helper::writeLog('admin-role-sync-permissions', $warehousesToUpdate);
            // 插入角色 permissions 到新表
            foreach ($rolePermissionsGroupByWarehouse as $warehouse_id => $groups) {
                // 为了避免性能问题，只对需要更新的仓库的权限进行更新
                if (in_array($warehouse_id, $warehousesToUpdate)) {
                    Helper::writeLog('admin-role-sync-permissions', '仓库:' . $warehouse_id);

                    // 删除该角色，该仓库下的权限策略
                    // 为什么要单个去删除，因为使用的扩展包没有删除指定角色、某个仓库策略的方法，直接删策略表（rules）的话，
                    // 因为本身扩展缓存或者其他未知的问题，会造成新增策略失败。
                    $this->rolePermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->eachById(function (AdminRolePermission $rolePermission) {
                            // 如果是实际权限，删除对应的策略
                            if (!$rolePermission->ismenu) {
                                Enforcer::deletePermissionForUser(
                                    'r_' . $rolePermission->role_id,
                                    (string)$rolePermission->warehouse_id,
                                    $rolePermission->permission,
                                    $rolePermission->admin_attributes,
                                    $rolePermission->effect
                                );
                            }
                        });

                    // 删除该角色，该仓库下的权限列表
                    // 解释下为什么要再这里批量删，而不上在上面的 each 方法中删除，
                    // 因为整个操作时在事务中，在 each 中删除以后，下面再新增会出现最终新增失败的问题。
                    $this->rolePermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->delete();

                    // 重新插入权限
                    foreach ($groups as $group) {
                        $groupPermission = AdminRolePermission::create([
                            'role_id'       => $this->id,
                            'warehouse_id'  => $warehouse_id,
                            'group'         => $group['group'],
                            'permission'    => $group['permission'],
                            'ismenu'        => $group['ismenu'],
                        ]);
                        foreach ($group['children'] as $permissions) {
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
                            }
                        }
                    }

                    // 重新插入策略表
                    $this->rolePermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->where('ismenu', false)
                        ->orderBy('id')
                        ->chunk(100, function ($adminRolePermissions) {
                            foreach ($adminRolePermissions as $permission) {
                                $res = Enforcer::addPermissionForUser(
                                    'r_' . $permission->role_id,
                                    (string)$permission->warehouse_id,
                                    $permission->permission,
                                    $permission->admin_attributes,
                                    $permission->effect
                                );
                                Helper::writeLog('admin-role-sync-permissions', '策略-' . $permission->permission . '-是否添加成功');
                                Helper::writeLog('admin-role-sync-permissions', (string)$res);
                            }
                        });
                }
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
}
