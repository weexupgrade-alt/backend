<?php

namespace App\Models\Acl;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kalnoy\Nestedset\NodeTrait;
use OwenIt\Auditing\Contracts\Auditable;

class AdminPermission extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use NodeTrait;
    use SoftDeletes;

    protected $fillable = [
        'key',
        'name',
        'name_en',
        'values',
        'depend_permissions',
        'related_menus',
        'parent_id',
        '_lft',
        '_rgt',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'values' => 'array',
        'depend_permissions' => 'array',
        'related_menus' => 'array',
    ];

    protected $hidden = [
        '_lft',
        '_rgt',
    ];
}
