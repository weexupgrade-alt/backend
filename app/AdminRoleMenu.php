<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;

class AdminRoleMenu extends AppModel
{
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'admin_role_id',
        'menu_keys',
        'warehouse_id',
    ];

    protected $casts = [
        'menu_keys' => 'array',
    ];
}
