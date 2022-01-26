<?php

namespace App;

use App\Interfaces\RoleUserContract;
use App\Traits\RoleUser;
use Kra8\Snowflake\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;

class UserEmployee extends AuthenticatableUser implements
    RoleUserContract,
    Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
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
