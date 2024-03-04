<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Kalnoy\Nestedset\NodeTrait;

class AdminRolePermission extends AppModel
{
    use HasSnowflakePrimary;
    use NodeTrait;

    protected $fillable = [
        'role_id',
        'warehouse_id',
        'group',
        'permission',
        'admin_attributes',
        'attributes',
        'ismenu',
        'effect',
    ];

    protected $casts = [
        'ismenu'        => 'boolean',
    ];

    protected $hidden = [
        '_lft',
        '_rgt',
        'created_at',
        'updated_at'
    ];
}
