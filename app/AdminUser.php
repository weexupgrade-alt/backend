<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Traits\RoleUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;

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

    protected $appends = ['warehouse_code', 'role_name'];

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

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public static function ownUsers($current = null)
    {
        $userIDs = [];
        $currentAdmin = $current ?: \Auth::guard('admin')->user();

        if ($currentAdmin) {
            $users = User::withoutGlobalScope(
                \App\Scopes\DataAccessScope::class
            )
                ->where('admin_user_id', $currentAdmin->id)
                ->get();

            if ($users) {
                $userIDs = $users->pluck("id")->all();
            }
        }

        return $userIDs;
    }

    public static function ownPermissions($warehouse = null)
    {
        $permissions = [];
        $currentAdmin = \Auth::guard('admin')->user();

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
        $messageServer = app('message_server')->getUnreadMessage($this->messageIdentification(),'main',1,$limit);
        return $messageServer ? $messageServer['data'] : 0;
    }
}
