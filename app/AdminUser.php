<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Traits\RoleUser;
use Illuminate\Foundation\Auth\User as Authenticatable;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\AdminUser
 *
 * @property int $id
 * @property string $name
 * @property string $username
 * @property string $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $role_id
 * @property int|null $parent_admin_id
 * @property int $default_warehouse
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\UserManagerProfit[] $profits
 * @property-read int|null $profits_count
 * @property-read \App\AdminRole|null $role
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\User[] $users
 * @property-read int|null $users_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereDefaultWarehouse($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereParentAdminId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereRoleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminUser whereUsername($value)
 * @mixin \Eloquent
 */
class AdminUser extends Authenticatable implements RoleUserContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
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

    public static function ownUsers()
    {
        $userIDs = [];
        $currentAdmin = \Auth::guard('admin')->user();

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

    public static function ownPermissions($warehouseId = null)
    {
        $permissions = [];
        $currentAdmin = \Auth::guard('admin')->user();

        if ($currentAdmin) {
            $permissions = $currentAdmin->role->permissions($warehouseId);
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
        return app('message_server')->getUnreadMessageCount(
            $this->messageIdentification()
        )['data'];
    }

    public function unreadMessages($limit)
    {
        return app('message_server')->getUnreadMessage(
            $this->messageIdentification(),
            'main',
            1,
            $limit
        )['data'];
    }
}
