<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Services\SingletonPool\PoolAdminUserOwnUsers;
use App\Traits\AdminRoleUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * App\AdminUser
 * @package App
 *
 * @property \App\AdminRole|null $role
 * @property int $id
 * @property string $email
 * @property int $role_id
 * @property int $password_verify
 * @property int $default_warehouse
 * @method static \Illuminate\Notifications\RoutesNotifications|User notify($value)
 */
class AdminUser extends Authenticatable implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    // 暂时保留原有鉴权方式，切换时替换对应的 trait 类及调用
    // use RoleUser;
    use AdminRoleUser;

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
        'admin_user_permissions',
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
        return $this->hasMany(UserManagerProfit::class);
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
        $currentAdmin = Auth::guard('admin')->user();

        if ($currentAdmin) {
            $permissions = $currentAdmin->role->permissions($warehouse);
        }

        return $permissions;
    }

    // 计算客户经理分成，待调整优化
    public function getProfit($type, $start = null, $end = null)
    {
        return '';
    }

    public function messageIdentification()
    {
        return $this->id . 'admin';
    }

    public function unreadMessageCount()
    {
        $messageServer = app('message_server')->getUnreadMessageCount($this->messageIdentification());
        return $messageServer ? $messageServer['data'] : 0;
    }

    public function unreadMessages($limit)
    {
        $messageServer = app('message_server')->getUnreadMessage($this->messageIdentification(), 'main', 1, $limit);
        return $messageServer ? $messageServer['data'] : 0;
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
     * @param array $warehousesToUpdate 需要更新的仓库ids [1, 2]
     * @return void
     */
    public function syncPermissions(array $adminUserPermissionsGroupByWarehouse, array $warehousesToUpdate)
    {
        DB::transaction(function () use ($adminUserPermissionsGroupByWarehouse, $warehousesToUpdate) {
            Helper::writeLog('admin-user-sync-permissions', '管理员:' . $this->id);
            Helper::writeLog('admin-user-sync-permissions', '需要更新的仓库');
            Helper::writeLog('admin-user-sync-permissions', $warehousesToUpdate);

            // 插入管理员 permissions 到新表
            foreach ($adminUserPermissionsGroupByWarehouse as $warehouse_id => $groups) {
                // 为了避免性能问题，只对需要更新的仓库的权限进行更新
                if (in_array($warehouse_id, $warehousesToUpdate)) {
                    Helper::writeLog('admin-user-sync-permissions', '仓库:' . $warehouse_id);

                    // 删除该管理员，该仓库下的权限策略
                    // 为什么要单个去删除，因为使用的扩展包没有删除指定管理员、某个仓库策略的方法，直接删策略表（rules）的话，
                    // 因为本身扩展缓存或者其他未知的问题，会造成新增策略失败。
                    $this->adminUserPermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->eachById(function (AdminUserPermission $adminUserPermission) {
                            // 如果是实际权限，删除对应的策略
                            if (!$adminUserPermission->ismenu) {
                                Enforcer::deletePermissionForUser(
                                    $adminUserPermission->admin_user_id,
                                    (string)$adminUserPermission->warehouse_id,
                                    $adminUserPermission->permission,
                                    $adminUserPermission->admin_attributes,
                                    $adminUserPermission->effect
                                );
                            }
                        });

                    // 删除该管理员，该仓库下的权限列表
                    // 解释下为什么要再这里批量删，而不上在上面的 each 方法中删除，
                    // 因为整个操作时在事务中，在 each 中删除以后，下面再新增会出现最终新增失败的问题。
                    $this->adminUserPermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->delete();

                    // 重新插入权限
                    foreach ($groups as $group) {
                        $groupPermission = AdminUserPermission::create([
                            'admin_user_id' => $this->id,
                            'warehouse_id'  => $warehouse_id,
                            'group'         => $group['group'],
                            'permission'    => $group['permission'],
                            'ismenu'        => $group['ismenu'],
                        ]);
                        foreach ($group['children'] as $permissions) {
                            $subGroupPermission = AdminUserPermission::create(
                                [
                                    'admin_user_id' => $this->id,
                                    'warehouse_id'  => $warehouse_id,
                                    'group'         => $permissions['group'],
                                    'permission'    => $permissions['permission'],
                                    'ismenu'        => $permissions['ismenu'],
                                ],
                                $groupPermission
                            );
                            foreach ($permissions['children'] as $permission) {
                                AdminUserPermission::create(
                                    [
                                        'admin_user_id'     => $this->id,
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
                    $this->adminUserPermissions()
                        ->where('warehouse_id', $warehouse_id)
                        ->where('ismenu', false)
                        ->chunkById(100, function ($adminUserPermissions) {
                            foreach ($adminUserPermissions as $permission) {
                                $res = Enforcer::addPermissionForUser(
                                    (string)$permission->admin_user_id,
                                    (string)$permission->warehouse_id,
                                    $permission->permission,
                                    $permission->admin_attributes,
                                    $permission->effect,
                                );
                                Helper::writeLog('admin-user-sync-permissions', '策略-' . $permission->permission . '-是否添加成功');
                                Helper::writeLog('admin-user-sync-permissions', (string)$res);
                            }
                        });
                }
            }
        });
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
