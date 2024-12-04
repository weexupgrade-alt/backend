<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kalnoy\Nestedset\NodeTrait;

class AdminUserPermission extends AppModel
{
    use HasSnowflakePrimary;
    use NodeTrait;
    use SoftDeletes;

    protected $fillable = [
        'admin_user_id',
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
