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
     * @return void
     */
    public function syncPermissions(array $rolePermissionsGroupByWarehouse)
    {
        DB::transaction(function () use ($rolePermissionsGroupByWarehouse) {
            $this->rolePermissions()->delete();

            // 插入角色 permissions 到新表
            foreach ($rolePermissionsGroupByWarehouse as $warehouse_id => $groups) {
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
            }

            Enforcer::deletePermissionsForUser('r_' . $this->id);
            $this->rolePermissions()->where('ismenu', false)->chunk(100, function ($adminRolePermissions) {
                foreach ($adminRolePermissions as $permission) {
                    Enforcer::addPermissionForUser(
                        'r_' . $permission->role_id,
                        (string)$permission->warehouse_id,
                        $permission->permission,
                        $permission->admin_attributes,
                        $permission->effect
                    );
                }
            });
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
