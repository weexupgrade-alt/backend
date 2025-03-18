<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\HasSnowflakePrimary;
use App\Traits\Role;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserEmployeeRole
 *
 * @property int $id
 * @property string $name
 * @property int $user_id
 * @property array $permissions
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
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
