<?php

namespace App;

use App\Interfaces\RoleContract;
use App\Traits\Role;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\AdminRole
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property array $permissions
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole wherePermissions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\AdminRole whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class AdminRole extends AppModel implements RoleContract, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use Role;

    protected $fillable = ['name', 'permissions'];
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
        return $this->name == '超级管理';
    }

    public function permissions($warehouseId)
    {
        $warehouseCode = Warehouse::find($warehouseId)->code;

        $permissions = $this->permissions;
        if (!isset($permissions[$warehouseCode])) {
            return [];
        }

        $res = [];
        $permissions = $permissions[$warehouseCode];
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
