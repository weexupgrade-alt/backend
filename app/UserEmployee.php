<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Traits\RoleUser;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\UserEmployee
 *
 * @property int $id
 * @property int $role_id
 * @property int $user_id
 * @property string $username
 * @property string $password
 * @property string $name
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \App\UserEmployeeRole $role
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereRememberToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereRoleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\UserEmployee whereUsername($value)
 * @mixin \Eloquent
 */
class UserEmployee extends AuthenticatableUser implements
    RoleUserContract,
    Auditable
{
    use \OwenIt\Auditing\Auditable;
    use RoleUser;

    protected $fillable = [
        'role_id',
        'name',
        'username',
        'user_id',
        'password',
    ];

    public function getValidateRules()
    {
        return [
            'name' => 'required',
            'username' => 'required',
            'role_id' => 'required',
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
}
