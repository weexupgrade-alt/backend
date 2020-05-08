<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\Role;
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
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole wherePermissions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployeeRole whereUserId($value)
 * @mixin \Eloquent
 */
class UserEmployeeRole extends AppModel implements RoleContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use Role;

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
