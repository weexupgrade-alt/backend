<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Traits\HasSnowflakePrimary;
use App\Traits\RoleUser;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use Tymon\JWTAuth\Contracts\JWTSubject;
use App\Helper;

/**
 * App\UserEmployee
 *
 * @property int $id
 * @property int $user_id
 * @property string $username
 * @property string $password
 * @property string $name
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property array $permissions
 * @property bool $status
 * @property int|null $default_warehouse
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $permission_list
 * @property-read \App\UserEmployeeRole|null $role
 * @property-read \App\User $user
 */
class UserEmployee extends AuthenticatableUser implements
    RoleUserContract,
    Auditable,
    JWTSubject
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use RoleUser;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'username',
        'permissions',
        'status',
        'user_id',
        'password',
        'default_warehouse',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = ['password', 'remember_token'];

    protected $appends = ['permission_list'];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function getValidateRules()
    {
        return [
            'name' => 'required',
            'username' => 'required',
            'permissions' => 'required',
            'user_id' => 'required',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function role()
    {
        return $this->belongsTo(UserEmployeeRole::class, 'role_id');
    }

    public function setPasswordAttribute($value)
    {
        if (empty($value)) {
            return;
        }

        $this->attributes['password'] = bcrypt($value);
    }

    public function getPermissionListAttribute()
    {
        return static::getPermissionList();
    }

    /**
     * 获取权限列表（支持多语言）
     *
     * @return array
     */
    public static function getPermissionList()
    {
        $permissions = config('employee_permissions');
        if (\App::getLocale() != 'zh_CN') {
            $permissions = static::replaceNameWithNameEn($permissions);
        }
        return $permissions;
    }

    /**
     * 替换权限列表中的 'name' 为 'name_en'
     *
     * @param array $array
     * @return array
     */
    public static function replaceNameWithNameEn(array $array): array
    {
        foreach ($array as $key => &$value) {
            if (is_array($value)) {
                $value = static::replaceNameWithNameEn($value); // 递归处理子数组
            }
        }

        // 如果存在 'name_en'，则替换 'name'
        if (isset($array['name_en'])) {
            $array['name'] = $array['name_en'];
        }

        return $array;
    }

    public function getPermissions()
    {
        $available = [
            'user.dashboard',
            'home.account.confirmed-clause',
            'home.bar',
            'home.me',
            'home.backend-task.index',
            'home.backend-task.active-num',
            'home.backend-task.select-excel-read',
            'home.backend-task.details',
            'home.ram.logout',
            'home.ram.me',
            'home.ram.refresh',
            'home.save.system.notification.record',
        ];

        $res = [];
        foreach ($this->permissions as $group) {
            foreach ($group as $p) {
                if (str_contains($p, ",")) {
                    $res = array_merge($res, explode(",", $p));
                } else {
                    $res[] = $p;
                }
            }
        }

        $res = array_merge($res, $available);

        return $res;
    }

    public static function getUserEmployeeToken()
    {
        try {
            return \Auth::guard('web')->getPayload()['employee_token'];
        } catch (\Throwable $th) {
            return response()->json([
                'data' => [],
                'meta' => [],
                'message' => Helper::trans('auth.common.unauthenticated'),
                'code' => 401,
            ], 401, [], JSON_UNESCAPED_UNICODE);
        }
    }
}
