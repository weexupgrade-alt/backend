<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\SoftDeletes;
use Kalnoy\Nestedset\NodeTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\AdminUserPermission
 *
 * @property int $id
 * @property int|null $admin_user_id
 * @property int|null $warehouse_id
 * @property string|null $group
 * @property string|null $permission
 * @property string|null $admin_attributes
 * @property string|null $attributes
 * @property string|null $effect
 * @property bool $ismenu
 * @property int $_lft
 * @property int $_rgt
 * @property int|null $parent_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Kalnoy\Nestedset\Collection|AdminUserPermission[] $children
 * @property-read int|null $children_count
 * @property-read AdminUserPermission|null $parent
 * @method static \Kalnoy\Nestedset\Collection|static[] all($columns = ['*'])
 * @method static \Kalnoy\Nestedset\Collection|static[] get($columns = ['*'])
 */
class AdminUserPermission extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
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
