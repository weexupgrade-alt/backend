<?php

namespace App\Models\Acl;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kalnoy\Nestedset\NodeTrait;

class AdminPermission extends Model
{
    use HasSnowflakePrimary;
    use NodeTrait;
    use SoftDeletes;

    protected $fillable = [
        'key',
        'name',
        'name_en',
        'values',
        'depend_permissions',
        'parent_id',
        '_lft',
        '_rgt',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'values' => 'array',
        'depend_permissions' => 'array',
    ];

    protected $hidden = [
        '_lft',
        '_rgt',
    ];
}
