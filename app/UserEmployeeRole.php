<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\Role;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

class UserEmployeeRole extends AppModel implements RoleContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use Role;
    use SoftDeletes;

    protected $fillable = ['name', 'user_id', 'permissions'];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function getValidateRules()
    {
        return [
            'name' => 'required',
        ];
    }

    public function isSuperAdmin()
    {
        return false;
    }

    public function permissions($warehouseId)
    {
        return $this->permissions;
    }
}
