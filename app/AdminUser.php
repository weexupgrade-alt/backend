<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Models\Acl\AdminPermission;
use App\Services\Global\SingletonPool\PoolAdminUserOwnUsers;
use App\Services\Menu\MenuService;
use App\Traits\AdminRoleUser;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * App\AdminUser
 *
 * @package App
 * @property \App\AdminRole|null $role
 * @property int $id
 * @property string $email
 * @property int $role_id
 * @property int $password_verify
 * @property int $default_warehouse
 * @property string $name
 * @property string $username
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $parent_admin_id
 * @property array $menuData
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Kalnoy\Nestedset\Collection|\App\AdminUserPermission[] $adminUserPermissions
 * @property-read int|null $admin_user_permissions_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $admin_user_permissions
 * @property-read mixed $assigned_users
 * @property-read mixed $is_special_admin
 * @property-read mixed $role_name
 * @property-read mixed $warehouse_code
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\DeprecatedUserManagerProfit[] $profits
 * @property-read int|null $profits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\User[] $users
 * @property-read int|null $users_count
 */
class AdminUser extends Authenticatable implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    // 暂时保留原有鉴权方式，切换时替换对应的 trait 类及调用
    // use RoleUser;
    use AdminRoleUser;
    use SoftDeletes;

    protected $fillable = [
        'username',
        'password',
        'name',
        'role_id',
        'admin_user_id',
        'parent_admin_id',
        'default_warehouse',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $appends = [
        'warehouse_code',
        'role_name',
        'is_special_admin',
    ];

    public function role()
    {
        return $this->belongsTo(AdminRole::class, 'role_id');
    }

    public function adminUserPermissions()
    {
        return $this->hasMany(AdminUserPermission ::class, 'admin_user_id', 'id');
    }

    public function getAdminUserPermissionsAttribute()
    {
        $permissionsGroupByWarehouse = \array_flip(
            $this->adminUserPermissions()->groupBy('warehouse_id')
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

            $permissionsGroupByWarehouse[$key] = $this->adminUserPermissions()
                ->where('warehouse_id', $key)
                ->orderBy('id')
                ->get()
                ->makeHidden([
                    'id',
                    'admin_user_id',
                    'warehouse_id',
                    'parent_id'
                ])
                ->toTree();
        }

        return $permissionsGroupByWarehouse;
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function profits()
    {
        return $this->hasMany(DeprecatedUserManagerProfit::class);
    }

    public function getWarehouseCodeAttribute()
    {
        return Warehouse::find($this->default_warehouse)->code;
    }

    public function getAssignedUsersAttribute()
    {
        return self::ownUsers($this);
    }

    public function getRoleNameAttribute()
    {
        return $this->role->name ?? '';
    }

    public function getIsSpecialAdminAttribute()
    {
        return AdminRoleUser::isSpecialAdmin();
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public static function ownUsersFromPool($current = null)
    {
        $id = 'ownUsers_';
        $id .= $current ? $current->id : Auth::guard('admin')->user()->id;
        $sPool = PoolAdminUserOwnUsers::i();
        if (!$sPool->exists($id)) {
            $sPool->set($id, static::ownUsers($current));
        }
        return $sPool->get($id);
    }

    public static function ownUsers($current = null)
    {
        $userIDs = [];
        $currentAdmin = $current ?: Auth::guard('admin')->user();

        if ($currentAdmin) {
            $users = User::withoutGlobalScope(
                \App\Scopes\DataAccessScope::class
            )
                ->where('admin_user_id', $currentAdmin->id)
                ->get();

            if ($users->count() > 0) {
                $userIDs = $users->pluck("id")->all();
            }
        }

        return $userIDs;
    }

    public static function ownPermissions($warehouse = null)
    {
        $permissions = [];
        /** @var AdminUser $currentAdmin */
        $currentAdmin = Auth::guard('admin')->user();

        if ($currentAdmin) { /** @phpstan-ignore-line */
            // 获取角色权限
            $rolePermissions = $currentAdmin->role->rolePermissions()
                ->where('warehouse_id', $warehouse->id)
                ->where('ismenu', false)
                ->pluck('permission');

            // 获取管理员自定义权限
            $adminUserPermissions = $currentAdmin->adminUserPermissions()
                ->where('warehouse_id', $warehouse->id)
                ->where('ismenu', false)
                ->pluck('permission');

            // 合并
            $permissions = array_merge(
                $rolePermissions->toArray(),
                $adminUserPermissions->toArray()
            );
        }

        return $permissions;
    }


    /**
     * 分配角色
     * @param int $roleId
     * @return void
     */
    public function addRole(int $roleId)
    {
        Enforcer::addRoleForUser((string)$this->id, 'r_' . $roleId);
    }

    /**
     * 移除角色
     * @param int $roleId
     * @return void
     */
    public function deleteRole(int $roleId)
    {
        Enforcer::deleteRoleForUser((string)$this->id, 'r_' . $roleId);
    }

    /**
     * 同步管理员权限
     * @param array $adminUserPermissionsGroupByWarehouse 以仓库 id 为下标对的权限列表
     * @return void
     */
    public function syncPermissions(array $adminUserPermissionsGroupByWarehouse)
    {
        // @codingStandardsIgnoreStart
        DB::transaction(function () use ($adminUserPermissionsGroupByWarehouse) {
            Helper::writeLog('admin-user-sync-permissions', '管理员:' . $this->id);
            // 插入管理员 permissions 到新表
            foreach ($adminUserPermissionsGroupByWarehouse as $warehouse_id => $groups) {
                Helper::writeLog('admin-user-sync-permissions', '仓库:' . $warehouse_id);

                // 遍历一级权限组
                foreach ($groups as $group) {
                    // 查询对应的一级权限节点
                    /** @var AdminUserPermission $groupPermission */
                    $groupPermission = AdminUserPermission::query()
                        ->where('admin_user_id', $this->id)
                        ->where('warehouse_id', $warehouse_id)
                        ->where('group', $group['group'])
                        ->where('permission', $group['permission'])
                        ->where('ismenu', $group['ismenu'])
                        ->first();

                    // 删除权限
                    if (isset($group['deleted']) && true == $group['deleted']) {
                        if ($groupPermission) { /** @phpstan-ignore-line */
                            // 删除策略
                            $this->adminUserPermissions()
                                ->where('warehouse_id', $warehouse_id)
                                ->where('group', $group['group'])
                                ->where('ismenu', false)
                                ->eachById(function (AdminUserPermission $adminUserPermission) {
                                    // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                    if (
                                        !$this->adminUserPermissions()
                                            ->where('warehouse_id', $adminUserPermission->warehouse_id)
                                            ->where('id', '<>', $adminUserPermission->id)
                                            ->where('permission', $adminUserPermission->permission)
                                            ->where('ismenu', false)
                                            ->where('effect', $adminUserPermission->effect)
                                            ->exists()
                                    ) {
                                        $res = Enforcer::deletePermissionForUser(
                                            (string)$adminUserPermission->admin_user_id,
                                            (string)$adminUserPermission->warehouse_id,
                                            $adminUserPermission->permission,
                                            $adminUserPermission->admin_attributes ?? '',
                                            $adminUserPermission->effect
                                        );
                                        Helper::writeLog('admin-user-sync-permissions', '删除一级权限-策略-' . $adminUserPermission->permission . '-是否删除成功');
                                        Helper::writeLog('admin-user-sync-permissions', (string)$res);
                                    }
                                });

                            // 删除权限节点及所有子孙节点
                            $groupPermission->delete();
                        }

                    // 更新或新增
                    } else {
                        // 不存在一级权限节点则增加
                        if (!$groupPermission) { /** @phpstan-ignore-line */
                            /** @var AdminUserPermission $groupPermission */
                            $groupPermission = AdminUserPermission::create([
                                'admin_user_id'       => $this->id,
                                'warehouse_id'  => $warehouse_id,
                                'group'         => $group['group'],
                                'permission'    => $group['permission'],
                                'ismenu'        => $group['ismenu'],
                            ]);
                            Helper::writeLog('admin-user-sync-permissions', '不存在一级权限节点:' . json_encode($group, JSON_PRETTY_PRINT));
                        }

                        // 遍历二级权限组
                        foreach ($group['children'] as $permissions) {
                            // 查询对应的二级权限节点
                            /** @var AdminUserPermission $subGroupPermission */
                            $subGroupPermission = AdminUserPermission::query()
                                ->where('admin_user_id', $this->id)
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
                                        ->eachById(function (AdminUserPermission $adminUserPermission) {
                                            // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                            if (
                                                !$this->adminUserPermissions()
                                                    ->where('warehouse_id', $adminUserPermission->warehouse_id)
                                                    ->where('id', '<>', $adminUserPermission->id)
                                                    ->where('permission', $adminUserPermission->permission)
                                                    ->where('ismenu', false)
                                                    ->where('effect', $adminUserPermission->effect)
                                                    ->exists()
                                            ) {
                                                $res = Enforcer::deletePermissionForUser(
                                                    (string)$adminUserPermission->admin_user_id,
                                                    (string)$adminUserPermission->warehouse_id,
                                                    $adminUserPermission->permission,
                                                    $adminUserPermission->admin_attributes ?? '',
                                                    $adminUserPermission->effect
                                                );
                                                Helper::writeLog('admin-user-sync-permissions', '删除二级权限-策略-' . $adminUserPermission->permission . '-是否删除成功');
                                                Helper::writeLog('admin-user-sync-permissions', (string)$res);
                                            }
                                        });

                                    // 删除权限
                                    $subGroupPermission->delete();
                                }
                            // 更新或新增
                            } else {
                                // 不存在二级权限节点则增加
                                if (!$subGroupPermission) { /** @phpstan-ignore-line */
                                    /** @var AdminUserPermission $subGroupPermission */
                                    $subGroupPermission = AdminUserPermission::create(
                                        [
                                            'admin_user_id'       => $this->id,
                                            'warehouse_id'  => $warehouse_id,
                                            'group'         => $permissions['group'],
                                            'permission'    => $permissions['permission'],
                                            'ismenu'        => $permissions['ismenu'],
                                        ],
                                        $groupPermission
                                    );

                                    Helper::writeLog('admin-user-sync-permissions', '不存在二级权限节点:' . json_encode($permissions, JSON_PRETTY_PRINT));
                                // 删除二级权限节点下属权限条目及权限策略
                                } else {
                                    $subGroupPermission->children()
                                        ->eachById(function (AdminUserPermission $adminUserPermission) {
                                            // 如果是实际权限，删除对应的策略
                                            if (!$adminUserPermission->ismenu) {
                                                // 同一条路由，如果不存在当前权限以外的权限条目则删除策略
                                                if (
                                                    !$this->adminUserPermissions()
                                                        ->where('warehouse_id', $adminUserPermission->warehouse_id)
                                                        ->where('id', '<>', $adminUserPermission->id)
                                                        ->where('permission', $adminUserPermission->permission)
                                                        ->where('ismenu', false)
                                                        ->where('effect', $adminUserPermission->effect)
                                                        ->exists()
                                                ) {
                                                    $res = Enforcer::deletePermissionForUser(
                                                        (string)$adminUserPermission->admin_user_id,
                                                        (string)$adminUserPermission->warehouse_id,
                                                        $adminUserPermission->permission,
                                                        $adminUserPermission->admin_attributes,
                                                        $adminUserPermission->effect
                                                    );

                                                    Helper::writeLog('admin-user-sync-permissions', '更新二级权限-策略-' . $adminUserPermission->permission . '-是否删除成功');
                                                    Helper::writeLog('admin-user-sync-permissions', (string)$res);
                                                }
                                            }
                                        });
                                    $subGroupPermission->children()->delete();
                                    $subGroupPermission->save();
                                }

                                // 重新插入具体权限条目和权限策略
                                foreach ($permissions['children'] as $permission) {
                                    AdminUserPermission::create(
                                        [
                                            'admin_user_id'           => $this->id,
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
                                        $this->id,
                                        (string)$warehouse_id,
                                        $permission['permission'],
                                        $permission['admin_attributes'],
                                        $permission['effect'] ?? 'allow'
                                    );
                                    Helper::writeLog('admin-user-sync-permissions', '更新或增加-策略-' . $permission['permission'] . '-是否添加成功');
                                    Helper::writeLog('admin-user-sync-permissions', (string)$res);
                                }
                            }
                        }
                    }
                }
                // 同步管理员指定仓库的菜单
                $this->organizeAndSyncWarehouseMenuKeys($warehouse_id);
            }
        });
        // @codingStandardsIgnoreEnd
    }

    /**
     * 删除管理员权限
     * @return void
     */
    public function deletePermissions()
    {
        DB::transaction(function () {
            $this->adminUserPermissions()->delete();
            Enforcer::deletePermissionsForUser($this->id);
        });
    }

    /**
     * 获取管理员仓库菜单 keys
     * @return array
     */
    public function getWarehouseMenuKeysByWarehouseId(int $warehouse_id)
    {
        return AdminUserMenu::query()
            ->where('admin_user_id', $this->id)
            ->where('warehouse_id', $warehouse_id)
            ->value('menu_keys');
    }

    /**
     * 获取管理员指定仓库的可用菜单
     * @param int $warehouse_id
     * @return array
     */
    public function getWarehouseMenus($warehouse_id)
    {
        // 查询管理员所属角色指定仓库的菜单 keys
        $adminRoleWarehouseMenuKeys = (array)$this->role->getWarehouseMenuKeysByWarehouseId($warehouse_id);
        $adminUserWarehouseMenuKeys = (array)$this->getWarehouseMenuKeysByWarehouseId($warehouse_id);

        // 合并角色和用户的菜单 keys，如果有相同的 key，则合并他们的值
        $warehouseMenuKeys = array_merge_recursive($adminRoleWarehouseMenuKeys, $adminUserWarehouseMenuKeys);

        if (empty($warehouseMenuKeys)) {
            return [];
        }

        $menuService = app(MenuService::class);
        return $menuService->filterMenusByKeys(config('admin_menus'), $warehouseMenuKeys);
    }

    /**
     * 同步管理员仓库菜单
     * @param array $warehousesMenuKeys
     * @return void
     */
    public function syncWarehouseMenuKeys(array $warehousesMenuKeys)
    {
        foreach ($warehousesMenuKeys as $warehouseMenuKeys) {
            AdminUserMenu::updateOrCreate(
                [
                    'admin_user_id' => $this->id,
                    'warehouse_id' => $warehouseMenuKeys['warehouse_id'],
                ],
                [
                    'menu_keys' => $warehouseMenuKeys['menu_keys'],
                ]
            );
        }
    }

    /**
     * 整理管理员仓库菜单数据并同步
     * @param int $warehouse_id
     * @return void
     */
    public function organizeAndSyncWarehouseMenuKeys(int $warehouse_id)
    {
        // 1. 拿到所有二级权限的 key
        $subGroupPermissionKeys = AdminUserPermission::query()
            ->where('admin_user_id', $this->id)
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

        $warehousesMenuKeys = [
            [
                'warehouse_id' => $warehouse_id,
                'menu_keys' => $mergedMenus,
            ]
        ];

        // 4. 同步角色仓库菜单
        $this->syncWarehouseMenuKeys($warehousesMenuKeys);
    }

    /**
     * 获取用户默认仓库对应的币种
     * @return string
     */
    public function getDefaultWarehouseCurrency()
    {
        /** @var Warehouse $warehouse */
        $warehouse = Warehouse::query()->findOrFail($this->default_warehouse);

        return $warehouse->currency;
    }
}
