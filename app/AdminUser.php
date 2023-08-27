<?php

namespace App;

use App\Exceptions\LogicException;
use App\Interfaces\RoleUserContract;
use App\Services\SingletonPool\PoolAdminUserOwnUsers;
use App\Traits\RoleUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Facades\Auth;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * App\AdminUser
 * @package App
 *
 * @property \App\AdminRole|null $role
 * @property string $email
 * @property int $default_warehouse
 * @method static \Illuminate\Notifications\RoutesNotifications|User notify($value)
 */
class AdminUser extends Authenticatable implements RoleUserContract, Auditable, JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    use RoleUser;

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

    protected $appends = ['warehouse_code', 'role_name', 'is_special_admin'];

    public function role()
    {
        return $this->belongsTo(AdminRole::class, 'role_id');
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
        return $this->role->name;
    }

    public function getIsSpecialAdminAttribute()
    {
        return RoleUser::isSpecialAdmin();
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
