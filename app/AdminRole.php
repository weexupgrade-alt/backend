<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\Role;
use App\Traits\HasSnowflakePrimary;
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
    protected $appends = ['permission_list'];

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
}
